<?php

namespace App\Services;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BillingService
{
    private const OPEN_STATUSES = ['unpaid', 'pending_verification', 'partial'];

    public function invoices(
        int $kosId,
        User $user,
        ?string $status = null,
        string $tenancyStatus = 'active',
    ): array {
        $role = $this->authorize($kosId, $user, ['owner', 'manager', 'resident']);
        if ($role === 'resident') {
            $tenancyStatus = 'active';
        } else {
            abort_unless(in_array($tenancyStatus, ['active', 'ended'], true), 422, 'Status sewa tidak valid.');
        }

        $adjustments = DB::table('invoice_adjustments as a')
            ->selectRaw('COALESCE(SUM(a.amount), 0)')
            ->whereColumn('a.invoice_id', 'i.id')
            ->whereColumn('a.kos_id', 'i.kos_id')
            ->where('a.status', 'approved')
            ->whereIn('a.type', ['reduce', 'waive']);
        $confirmedPayments = DB::table('payments as p')
            ->selectRaw('COALESCE(SUM(p.amount), 0)')
            ->whereColumn('p.invoice_id', 'i.id')
            ->whereColumn('p.kos_id', 'i.kos_id')
            ->where('p.status', 'confirmed');
        $pendingPayments = DB::table('payments as pp')
            ->selectRaw('COUNT(*)')
            ->whereColumn('pp.invoice_id', 'i.id')
            ->whereColumn('pp.kos_id', 'i.kos_id')
            ->where('pp.status', 'pending');

        $query = DB::table('invoices as i')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'i.tenancy_id')->on('t.kos_id', '=', 'i.kos_id');
            })
            ->join('rooms as r', function ($join): void {
                $join->on('r.id', '=', 't.room_id')->on('r.kos_id', '=', 't.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->where('i.kos_id', $kosId)
            ->where('t.status', $tenancyStatus)
            ->select([
                'i.id',
                'i.tenancy_id',
                't.status as tenancy_status',
                'i.period',
                'i.amount',
                'i.due_date',
                'i.promised_date',
                'i.status',
                'u.name as resident_name',
                'u.avatar_file',
                'r.number as room_number',
            ])
            ->selectSub($adjustments, 'reduced')
            ->selectSub($confirmedPayments, 'paid')
            ->selectSub($pendingPayments, 'pending_payments');
        if ($role === 'resident') {
            $query->where('t.user_id', $user->id);
        }
        if ($status !== null && $status !== 'overdue') {
            $query->where('i.status', $status);
        }

        return $query->orderByDesc('i.period')
            ->orderBy('r.number')
            ->limit(500)
            ->get()
            ->map(static function (\stdClass $invoice) use ($status): ?array {
                $amount = (int) $invoice->amount;
                $reduced = (int) $invoice->reduced;
                $paid = (int) $invoice->paid;
                $remaining = $amount - $reduced - $paid;
                $effectiveDue = (string) ($invoice->promised_date ?? $invoice->due_date);
                $overdue = $remaining > 0
                    && in_array($invoice->status, self::OPEN_STATUSES, true)
                    && $effectiveDue < now()->toDateString();
                if ($status === 'overdue' && ! $overdue) {
                    return null;
                }

                $avatar = (string) ($invoice->avatar_file ?? '');

                return [
                    'id' => (int) $invoice->id,
                    'tenancy_id' => (int) $invoice->tenancy_id,
                    'tenancy_status' => $invoice->tenancy_status,
                    'period' => substr((string) $invoice->period, 0, 7),
                    'amount' => $amount,
                    'reduced' => $reduced,
                    'paid' => $paid,
                    'remaining' => $remaining,
                    'due_date' => (string) $invoice->due_date,
                    'promised_date' => $invoice->promised_date,
                    'effective_due' => $effectiveDue,
                    'status' => $invoice->status,
                    'overdue' => $overdue,
                    'has_pending_payment' => (int) $invoice->pending_payments > 0,
                    'resident_name' => $invoice->resident_name,
                    'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'room_number' => (string) $invoice->room_number,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function generate(int $kosId, User $user, string $period): int
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        abort_unless(preg_match('/\A\d{4}-\d{2}\z/', $period) === 1, 422, 'Periode harus berformat YYYY-MM.');
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', $period.'-01');
        $dateErrors = DateTimeImmutable::getLastErrors();
        abort_unless(
            $first !== false && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)),
            422,
            'Periode tidak valid.',
        );
        $monthEnd = $first->modify('last day of this month')->format('Y-m-d');
        $firstDay = $first->format('Y-m-d');

        return DB::transaction(function () use ($kosId, $first, $firstDay, $monthEnd): int {
            $tenancies = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('status', 'active')
                ->where('start_date', '<=', $monthEnd)
                ->where(function ($query) use ($firstDay): void {
                    $query->whereNull('end_date')->orWhere('end_date', '>=', $firstDay);
                })
                ->lockForUpdate()
                ->whereIn('billing_cycle', ['monthly', 'yearly'])
                ->get(['id', 'due_day', 'monthly_price', 'billing_cycle', 'start_date', 'end_date']);
            $created = 0;
            foreach ($tenancies as $tenancy) {
                if ($tenancy->billing_cycle === 'yearly' && substr((string) $tenancy->start_date, 5, 2) !== $first->format('m')) {
                    continue;
                }
                if ($tenancy->billing_cycle === 'yearly' && $tenancy->end_date !== null
                    && $tenancy->end_date <= $first->format('Y-m').substr((string) $tenancy->start_date, 7, 3)) {
                    continue;
                }
                $exists = DB::table('invoices')
                    ->where('tenancy_id', $tenancy->id)
                    ->where('period', $firstDay)
                    ->exists();
                if ($exists) {
                    continue;
                }

                $dueDate = $first->modify('+'.((int) $tenancy->due_day - 1).' days')->format('Y-m-d');
                $created += DB::table('invoices')->insertOrIgnore([
                    'kos_id' => $kosId,
                    'tenancy_id' => $tenancy->id,
                    'period' => $firstDay,
                    'amount' => $tenancy->monthly_price,
                    'due_date' => $dueDate,
                    'created_at' => now(),
                ]);
            }

            return $created;
        });
    }

    public function submitTransfer(
        int $kosId,
        int $invoiceId,
        User $user,
        int $amount,
        UploadedFile $proof,
        NotificationService $notifications,
    ): int {
        $this->authorize($kosId, $user, ['resident']);
        $extension = match ($proof->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => null,
        };
        abort_if($extension === null, 422, 'Bukti harus berupa JPG, PNG, WEBP, atau PDF.');

        $fileName = bin2hex(random_bytes(16)).'.'.$extension;
        $path = 'payment-proofs/'.$fileName;
        $stored = false;
        try {
            $paymentId = DB::transaction(function () use ($kosId, $invoiceId, $user, $amount, $proof, $fileName, $notifications, &$stored): int {
                $invoice = $this->invoiceState($kosId, $invoiceId);
                abort_unless((int) $invoice->user_id === $user->id, 403, 'Ini bukan tagihan kamu.');
                $this->assertPayable($invoice, $amount);

                $storedPath = Storage::disk('local')->putFileAs('payment-proofs', $proof, $fileName);
                if ($storedPath === false) {
                    throw new RuntimeException('Bukti pembayaran gagal disimpan.');
                }
                $stored = true;

                $paymentId = (int) DB::table('payments')->insertGetId([
                    'kos_id' => $kosId,
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'method' => 'transfer',
                    'proof_url' => $fileName,
                    'status' => 'pending',
                    'created_at' => now(),
                ]);
                $this->recalculate($kosId, $invoiceId);
                $notifications->notifyKosStaff(
                    $kosId,
                    $user->id,
                    'payment',
                    'Pembayaran menunggu konfirmasi',
                    $user->name.' mengirim bukti transfer Rp'.number_format($amount, 0, ',', '.').' untuk kamar '.DB::table('rooms')->where('id', DB::table('tenancies')->join('invoices', 'invoices.tenancy_id', '=', 'tenancies.id')->where('invoices.id', $invoiceId)->value('tenancies.room_id'))->value('number').'. Periksa buktinya lalu konfirmasi.',
                    '/kos/'.$kosId.'/billing/'.$paymentId.'/pembayaran',
                );

                return $paymentId;
            });
            $stored = false;

            return $paymentId;
        } finally {
            if ($stored) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    public function recordCash(int $kosId, int $invoiceId, User $user, int $amount, ?string $note, UploadedFile $proof): int
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $extension = match ($proof->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => null,
        };
        abort_if($extension === null, 422, 'Bukti harus berupa JPG, PNG, WEBP, atau PDF.');
        $fileName = bin2hex(random_bytes(16)).'.'.$extension;
        $stored = false;

        try {
            $paymentId = DB::transaction(function () use ($kosId, $invoiceId, $user, $amount, $note, $proof, $fileName, &$stored): int {
                $invoice = $this->invoiceState($kosId, $invoiceId);
                $this->assertPayable($invoice, $amount);
                if (Storage::disk('local')->putFileAs('payment-proofs', $proof, $fileName) === false) {
                    throw new RuntimeException('Bukti pembayaran gagal disimpan.');
                }
                $stored = true;

                $paymentId = (int) DB::table('payments')->insertGetId([
                    'kos_id' => $kosId,
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'method' => 'cash',
                    'proof_url' => $fileName,
                    'note' => $note === null ? null : trim($note),
                    'status' => 'confirmed',
                    'confirmed_by' => $user->id,
                    'confirmed_at' => now(),
                    'created_at' => now(),
                ]);
                $this->recalculate($kosId, $invoiceId);

                return $paymentId;
            });
            $stored = false;

            return $paymentId;
        } finally {
            if ($stored) {
                Storage::disk('local')->delete('payment-proofs/'.$fileName);
            }
        }
    }

    public function adjustInvoice(
        int $kosId,
        int $invoiceId,
        User $user,
        string $type,
        ?int $amount,
        ?string $promisedDate,
        string $reason,
    ): array {
        $role = $this->authorize($kosId, $user, ['owner', 'manager']);
        $reason = trim($reason);
        abort_unless($reason !== '', 422, 'Alasan wajib diisi.');

        return DB::transaction(function () use ($kosId, $invoiceId, $user, $role, $type, $amount, $promisedDate, $reason): array {
            $invoice = $this->invoiceState($kosId, $invoiceId);
            abort_unless(in_array($invoice->status, self::OPEN_STATUSES, true), 409, 'Tagihan sudah selesai atau dibatalkan.');

            $amount = $amount ?? 0;
            if ($type === 'extend') {
                abort_unless($promisedDate !== null, 422, 'Tanggal janji wajib diisi.');
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $promisedDate);
                $dateErrors = DateTimeImmutable::getLastErrors();
                abort_unless(
                    $date !== false && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)),
                    422,
                    'Tanggal janji tidak valid.',
                );
                $effectiveDue = (string) ($invoice->promised_date ?? $invoice->due_date);
                abort_unless($promisedDate > $effectiveDue, 422, 'Tanggal janji harus setelah jatuh tempo saat ini.');
            } elseif ($type === 'reduce') {
                $remaining = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
                abort_unless($amount > 0 && $amount <= $remaining, 422, 'Nominal pengurangan harus antara 1 dan sisa tagihan.');
            } else {
                $amount = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
                abort_unless($amount > 0, 409, 'Tagihan sudah lunas.');
            }

            $autoApprove = $role === 'owner';
            if ($role === 'manager' && $type === 'extend') {
                $latestManagerDate = (new DateTimeImmutable((string) $invoice->due_date))
                    ->modify('+14 days')
                    ->format('Y-m-d');
                $autoApprove = $promisedDate <= $latestManagerDate;
            }
            $status = $autoApprove ? 'approved' : 'pending';
            $adjustmentId = DB::table('invoice_adjustments')->insertGetId([
                'kos_id' => $kosId,
                'invoice_id' => $invoiceId,
                'type' => $type,
                'amount' => $amount,
                'promised_date' => $type === 'extend' ? $promisedDate : null,
                'reason' => $reason,
                'status' => $status,
                'requested_by' => $user->id,
                'approved_by' => $autoApprove ? $user->id : null,
                'approved_at' => $autoApprove ? now() : null,
                'created_at' => now(),
            ]);

            if ($autoApprove) {
                $this->applyAdjustment($kosId, $invoiceId, $type, $promisedDate);
            }

            return ['id' => (int) $adjustmentId, 'status' => $status];
        });
    }

    public function requestAdjustment(int $kosId, int $invoiceId, User $user, string $type, ?int $amount, ?string $promisedDate, string $reason, NotificationService $notifications): int
    {
        $this->authorize($kosId, $user, ['resident']);
        $reason = trim($reason);
        abort_unless($reason !== '', 422, 'Alasan wajib diisi.');

        return DB::transaction(function () use ($kosId, $invoiceId, $user, $type, $amount, $promisedDate, $reason, $notifications): int {
            $invoice = $this->invoiceState($kosId, $invoiceId);
            abort_unless((int) $invoice->user_id === $user->id, 403, 'Ini bukan tagihan kamu.');
            abort_unless(in_array($invoice->status, self::OPEN_STATUSES, true), 409, 'Tagihan sudah selesai atau dibatalkan.');
            abort_if(DB::table('invoice_adjustments')->where('invoice_id', $invoiceId)->where('status', 'pending')->exists(), 409, 'Masih ada ajuan yang menunggu keputusan.');

            if ($type === 'extend') {
                abort_unless($promisedDate !== null && $promisedDate > (string) ($invoice->promised_date ?? $invoice->due_date), 422, 'Tanggal janji harus setelah jatuh tempo saat ini.');
            } else {
                $remaining = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
                abort_unless($amount !== null && $amount > 0 && $amount <= $remaining, 422, 'Nominal potongan harus antara 1 dan sisa tagihan.');
            }

            $id = (int) DB::table('invoice_adjustments')->insertGetId([
                'kos_id' => $kosId,
                'invoice_id' => $invoiceId,
                'type' => $type,
                'amount' => $type === 'reduce' ? $amount : 0,
                'promised_date' => $type === 'extend' ? $promisedDate : null,
                'reason' => $reason,
                'status' => 'pending',
                'requested_by' => $user->id,
                'created_at' => now(),
            ]);
            $notifications->notifyKosStaff($kosId, $user->id, 'adjustment', 'Ajuan keringanan baru', $user->name.' mengajukan '.($type === 'extend' ? 'tunda bayar sampai '.Carbon::parse($promisedDate)->locale('id')->translatedFormat('j F Y') : 'potongan Rp '.number_format((int) $amount, 0, ',', '.')).'. Alasan: '.$reason, '/kos/'.$kosId.'/approvals/adjustment/'.$id);

            return $id;
        });
    }

    public function myAdjustments(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['resident']);

        return DB::table('invoice_adjustments as a')
            ->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->join('tenancies as t', 't.id', '=', 'i.tenancy_id')
            ->where('a.kos_id', $kosId)->where('t.user_id', $user->id)->where('t.status', 'active')
            ->orderByDesc('a.id')->limit(50)
            ->get(['a.id', 'a.invoice_id', 'i.period', 'a.type', 'a.amount', 'a.promised_date', 'a.status', 'a.reason', 'a.created_at'])->all();
    }

    public function adjustments(int $kosId, User $user, ?string $status = null): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $query = DB::table('invoice_adjustments as a')
            ->join('invoices as i', function ($join): void {
                $join->on('i.id', '=', 'a.invoice_id')->on('i.kos_id', '=', 'a.kos_id');
            })
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'i.tenancy_id')->on('t.kos_id', '=', 'i.kos_id');
            })
            ->join('rooms as r', function ($join): void {
                $join->on('r.id', '=', 't.room_id')->on('r.kos_id', '=', 't.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('users as requester', 'requester.id', '=', 'a.requested_by')
            ->where('a.kos_id', $kosId)
            ->select([
                'a.id',
                'a.invoice_id',
                'i.period',
                'a.type',
                'a.amount',
                'a.promised_date',
                'a.reason',
                'a.status',
                'u.name as resident_name',
                'u.avatar_file',
                'r.number as room_number',
                'requester.name as requested_by',
                'a.created_at',
            ]);
        if ($status !== null) {
            $query->where('a.status', $status);
        }

        return $query->orderByDesc('a.id')->limit(200)->get()
            ->map(static fn (\stdClass $adjustment): array => [
                'id' => (int) $adjustment->id,
                'invoice_id' => (int) $adjustment->invoice_id,
                'period' => substr((string) $adjustment->period, 0, 7),
                'type' => $adjustment->type,
                'amount' => (int) $adjustment->amount,
                'promised_date' => $adjustment->promised_date,
                'reason' => $adjustment->reason,
                'status' => $adjustment->status,
                'resident_name' => $adjustment->resident_name,
                'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) ($adjustment->avatar_file)) === 1 ? '/api/public/avatars/'.$adjustment->avatar_file : null,
                'room_number' => (string) $adjustment->room_number,
                'requested_by' => $adjustment->requested_by,
                'created_at' => (string) $adjustment->created_at,
            ])
            ->all();
    }

    public function decideAdjustment(int $kosId, int $adjustmentId, User $user, bool $approve): void
    {
        $this->authorize($kosId, $user, ['owner']);

        DB::transaction(function () use ($kosId, $adjustmentId, $user, $approve): void {
            $adjustment = DB::table('invoice_adjustments')
                ->where('id', $adjustmentId)
                ->where('kos_id', $kosId)
                ->lockForUpdate()
                ->first(['invoice_id', 'type', 'amount', 'promised_date', 'status']);
            abort_if($adjustment === null, 404, 'Pengajuan keringanan tidak ditemukan.');
            abort_unless($adjustment->status === 'pending', 409, 'Pengajuan ini sudah diputuskan.');

            if (! $approve) {
                DB::table('invoice_adjustments')
                    ->where('id', $adjustmentId)
                    ->where('kos_id', $kosId)
                    ->update([
                        'status' => 'rejected',
                        'approved_by' => $user->id,
                        'approved_at' => now(),
                    ]);

                return;
            }

            $invoice = $this->invoiceState($kosId, (int) $adjustment->invoice_id);
            abort_unless(in_array($invoice->status, self::OPEN_STATUSES, true), 409, 'Tagihan sudah selesai atau dibatalkan.');
            $amount = (int) $adjustment->amount;
            $promisedDate = $adjustment->promised_date;
            if ($adjustment->type === 'extend') {
                abort_unless($promisedDate !== null, 409, 'Tanggal janji pengajuan tidak tersedia.');
                $effectiveDue = (string) ($invoice->promised_date ?? $invoice->due_date);
                abort_unless($promisedDate > $effectiveDue, 409, 'Tanggal jatuh tempo sudah berubah.');
            } elseif ($adjustment->type === 'reduce') {
                $remaining = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
                abort_unless($amount > 0 && $amount <= $remaining, 409, 'Sisa tagihan berubah dan pengajuan tidak berlaku.');
            } else {
                $amount = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
                abort_unless($amount > 0, 409, 'Tagihan sudah lunas.');
            }

            DB::table('invoice_adjustments')
                ->where('id', $adjustmentId)
                ->where('kos_id', $kosId)
                ->update([
                    'status' => 'approved',
                    'amount' => $amount,
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                ]);
            $this->applyAdjustment($kosId, (int) $adjustment->invoice_id, $adjustment->type, $promisedDate);
        });
    }

    public function decidePayment(int $kosId, int $paymentId, User $user, bool $confirm, ?string $note): void
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        DB::transaction(function () use ($kosId, $paymentId, $user, $confirm, $note): void {
            $payment = DB::table('payments')
                ->where('id', $paymentId)
                ->where('kos_id', $kosId)
                ->lockForUpdate()
                ->first(['status', 'invoice_id', 'note']);
            abort_if($payment === null, 404, 'Pembayaran tidak ditemukan.');
            abort_unless($payment->status === 'pending', 409, 'Pembayaran ini sudah diputuskan.');

            DB::table('payments')->where('id', $paymentId)->where('kos_id', $kosId)->update([
                'status' => $confirm ? 'confirmed' : 'rejected',
                'note' => trim((string) $note) === '' ? $payment->note : trim((string) $note),
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
            ]);
            $this->recalculate($kosId, (int) $payment->invoice_id);
        });
    }

    public function payments(int $kosId, User $user, ?string $status = null): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return $this->paymentList($kosId, $status);
    }

    public function myPayments(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['resident']);

        return $this->paymentList($kosId, null, $user->id);
    }

    private function paymentList(int $kosId, ?string $status, ?int $residentId = null): array
    {
        $query = DB::table('payments as p')
            ->join('invoices as i', function ($join): void {
                $join->on('i.id', '=', 'p.invoice_id')->on('i.kos_id', '=', 'p.kos_id');
            })
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'i.tenancy_id')->on('t.kos_id', '=', 'i.kos_id');
            })
            ->join('rooms as r', function ($join): void {
                $join->on('r.id', '=', 't.room_id')->on('r.kos_id', '=', 't.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->where('p.kos_id', $kosId)
            ->select([
                'p.id',
                'p.invoice_id',
                'i.period',
                'p.amount',
                'p.method',
                'p.proof_url',
                'p.status',
                'p.note',
                'u.name as resident_name',
                't.user_id',
                'u.avatar_file',
                'r.number as room_number',
                'p.created_at',
            ]);
        if ($status !== null) {
            $query->where('p.status', $status);
        }
        if ($residentId !== null) {
            $query->where('t.user_id', $residentId);
        }

        return $query->orderByRaw("CASE p.status WHEN 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('p.id')
            ->limit(200)
            ->get()
            ->map(static function (\stdClass $payment): array {
                $avatar = (string) ($payment->avatar_file ?? '');

                return [
                    'id' => (int) $payment->id,
                    'invoice_id' => (int) $payment->invoice_id,
                    'period' => substr((string) $payment->period, 0, 7),
                    'amount' => (int) $payment->amount,
                    'method' => $payment->method,
                    'has_proof' => $payment->proof_url !== null,
                    'status' => $payment->status,
                    'note' => $payment->note,
                    'resident_name' => $payment->resident_name,
                    'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'room_number' => (string) $payment->room_number,
                    'created_at' => (string) $payment->created_at,
                ];
            })
            ->all();
    }

    public function proof(int $kosId, int $paymentId, User $user): array
    {
        $role = $this->authorize($kosId, $user, ['owner', 'manager', 'resident']);
        $payment = DB::table('payments as p')
            ->join('invoices as i', function ($join): void {
                $join->on('i.id', '=', 'p.invoice_id')->on('i.kos_id', '=', 'p.kos_id');
            })
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'i.tenancy_id')->on('t.kos_id', '=', 'i.kos_id');
            })
            ->where('p.id', $paymentId)
            ->where('p.kos_id', $kosId)
            ->first(['p.proof_url', 't.user_id']);
        abort_if($payment === null, 404, 'Pembayaran tidak ditemukan.');
        abort_unless($role !== 'resident' || (int) $payment->user_id === $user->id, 403, 'Ini bukan bukti bayar kamu.');

        $fileName = (string) ($payment->proof_url ?? '');
        abort_unless(preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp|pdf)\z/', $fileName) === 1, 404, 'Bukti pembayaran tidak tersedia di penyimpanan Laravel.');
        $path = 'payment-proofs/'.$fileName;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'Bukti pembayaran tidak ditemukan di penyimpanan Laravel.');
        $mime = strtolower((string) $disk->mimeType($path));
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 404);

        return ['path' => $path, 'mime' => $mime];
    }

    private function invoiceState(int $kosId, int $invoiceId): \stdClass
    {
        $invoice = DB::table('invoices as i')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'i.tenancy_id')->on('t.kos_id', '=', 'i.kos_id');
            })
            ->where('i.id', $invoiceId)
            ->where('i.kos_id', $kosId)
            ->lockForUpdate()
            ->first([
                'i.amount',
                'i.status',
                'i.due_date',
                'i.promised_date',
                'i.paid_at',
                't.user_id',
            ]);
        abort_if($invoice === null, 404, 'Tagihan tidak ditemukan.');

        $invoice->reduced = (int) DB::table('invoice_adjustments')
            ->where('invoice_id', $invoiceId)
            ->where('kos_id', $kosId)
            ->where('status', 'approved')
            ->whereIn('type', ['reduce', 'waive'])
            ->sum('amount');
        $invoice->paid = (int) DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->where('kos_id', $kosId)
            ->where('status', 'confirmed')
            ->sum('amount');

        return $invoice;
    }

    private function assertPayable(\stdClass $invoice, int $amount): void
    {
        abort_unless(in_array($invoice->status, self::OPEN_STATUSES, true), 409, 'Tagihan ini sudah selesai atau dibatalkan.');
        $remaining = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
        abort_unless($amount > 0 && $amount <= $remaining, 422, 'Nominal pembayaran tidak valid (maksimal sisa tagihan).');
    }

    private function recalculate(int $kosId, int $invoiceId): void
    {
        $invoice = $this->invoiceState($kosId, $invoiceId);
        if ($invoice->status === 'cancelled') {
            return;
        }
        $remaining = (int) $invoice->amount - (int) $invoice->reduced - (int) $invoice->paid;
        $pending = DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->where('kos_id', $kosId)
            ->where('status', 'pending')
            ->exists();

        $status = match (true) {
            $remaining <= 0 && (int) $invoice->paid === 0 => 'waived',
            $remaining <= 0 => 'paid',
            (int) $invoice->paid > 0 => 'partial',
            $pending => 'pending_verification',
            default => 'unpaid',
        };
        DB::table('invoices')->where('id', $invoiceId)->where('kos_id', $kosId)->update([
            'status' => $status,
            'paid_at' => $status === 'paid' ? ($invoice->paid_at ?? now()) : null,
        ]);
    }

    private function applyAdjustment(int $kosId, int $invoiceId, string $type, ?string $promisedDate): void
    {
        if ($type === 'extend') {
            DB::table('invoices')->where('id', $invoiceId)->where('kos_id', $kosId)->update([
                'promised_date' => $promisedDate,
            ]);
        }

        $this->recalculate($kosId, $invoiceId);
    }

    private function authorize(int $kosId, User $user, array $roles): string
    {
        $role = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->value('role');
        abort_if($role === null, 403, 'Kamu bukan anggota kos ini.');
        abort_unless(in_array($role, $roles, true), 403, 'Akses ditolak.');

        return (string) $role;
    }
}
