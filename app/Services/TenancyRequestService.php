<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class TenancyRequestService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function myRequests(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['resident']);

        return $this->list($kosId, null, $user->id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function requests(int $kosId, User $user, ?string $status = null): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return $this->list($kosId, $status);
    }

    public function create(
        int $kosId,
        User $user,
        string $type,
        ?int $months,
        ?string $endDate,
        NotificationService $notifications,
    ): int {
        $this->authorize($kosId, $user, ['resident']);

        return DB::transaction(function () use ($kosId, $user, $type, $months, $endDate, $notifications): int {
            $tenancy = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id', 'lease_type']);
            abort_if($tenancy === null, 404, 'Kamu tidak punya sewa aktif di kos ini.');

            $requestedMonths = null;
            $requestedEndDate = null;
            if ($type === 'renew') {
                abort_unless($tenancy->lease_type === 'fixed', 422, 'Sewa bulanan lanjut otomatis, tidak perlu diperpanjang.');
                abort_unless($months !== null && $months >= 1 && $months <= 24, 422, 'Durasi perpanjangan harus 1–24 bulan.');
                $requestedMonths = $months;
            } else {
                abort_unless($endDate !== null, 422, 'Tanggal keluar wajib diisi.');
                abort_unless($endDate >= now()->toDateString(), 422, 'Tanggal keluar tidak boleh di masa lalu.');
                $requestedEndDate = $endDate;
            }

            $hasPending = DB::table('tenancy_requests')
                ->where('kos_id', $kosId)
                ->where('tenancy_id', $tenancy->id)
                ->where('status', 'pending')
                ->exists();
            abort_unless(! $hasPending, 409, 'Masih ada pengajuan yang menunggu keputusan.');

            $requestId = (int) DB::table('tenancy_requests')->insertGetId([
                'kos_id' => $kosId,
                'tenancy_id' => $tenancy->id,
                'type' => $type,
                'requested_months' => $requestedMonths,
                'requested_end_date' => $requestedEndDate,
                'requested_by' => $user->id,
                'status' => 'pending',
                'created_at' => now(),
            ]);
            $notifications->notifyKosStaff(
                $kosId,
                $user->id,
                'request',
                'Pengajuan menunggu persetujuan',
                'Ada pengajuan sewa baru yang menunggu keputusan.',
                '/kos/'.$kosId.'/approvals',
            );

            return $requestId;
        });
    }

    public function decide(
        int $kosId,
        int $requestId,
        User $user,
        bool $approve,
        ?int $proposedPrice,
        ?string $note,
        bool $override,
    ): void {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        DB::transaction(function () use ($kosId, $requestId, $user, $approve, $proposedPrice, $note, $override): void {
            $request = DB::table('tenancy_requests')
                ->where('kos_id', $kosId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first(['tenancy_id', 'type', 'requested_months', 'requested_end_date', 'status']);
            abort_if($request === null, 404, 'Pengajuan tidak ditemukan.');
            abort_unless($request->status === 'pending', 409, 'Pengajuan ini sudah diputuskan.');

            $decisionNote = trim((string) $note);
            if (! $approve) {
                DB::table('tenancy_requests')
                    ->where('kos_id', $kosId)
                    ->where('id', $requestId)
                    ->update([
                        'status' => 'rejected',
                        'note' => $decisionNote === '' ? null : $decisionNote,
                        'decided_by' => $user->id,
                        'decided_at' => now(),
                    ]);

                return;
            }

            $tenancy = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('id', $request->tenancy_id)
                ->lockForUpdate()
                ->first(['status', 'lease_type', 'end_date', 'monthly_price']);
            abort_if($tenancy === null, 404, 'Data sewa tidak ditemukan.');
            abort_unless($tenancy->status === 'active', 409, 'Sewa ini sudah tidak aktif.');

            if ($request->type === 'renew') {
                abort_unless($tenancy->lease_type === 'fixed', 409, 'Sewa bulanan tidak memerlukan perpanjangan.');
                if (! $override) {
                    $hasOverdueInvoice = DB::table('invoices')
                        ->where('kos_id', $kosId)
                        ->where('tenancy_id', $request->tenancy_id)
                        ->whereIn('status', ['unpaid', 'pending_verification', 'partial'])
                        ->whereRaw('COALESCE(promised_date, due_date) < ?', [now()->toDateString()])
                        ->exists();
                    abort_unless(! $hasOverdueInvoice, 409, 'Masih ada tagihan terlambat tanpa dispensasi. Selesaikan dahulu atau setujui dengan override.');
                }
                abort_unless($request->requested_months !== null, 409, 'Durasi pengajuan tidak tersedia.');
                abort_unless($proposedPrice === null || $proposedPrice >= 1, 422, 'Harga baru tidak valid.');
                $baseDate = $tenancy->end_date !== null && $tenancy->end_date > now()->toDateString()
                    ? $tenancy->end_date
                    : now()->toDateString();
                $newEndDate = Carbon::parse($baseDate)
                    ->addMonthsNoOverflow((int) $request->requested_months)
                    ->toDateString();

                DB::table('tenancies')
                    ->where('kos_id', $kosId)
                    ->where('id', $request->tenancy_id)
                    ->update([
                        'end_date' => $newEndDate,
                        'monthly_price' => $proposedPrice ?? $tenancy->monthly_price,
                        'updated_at' => now(),
                    ]);
            } else {
                abort_unless($request->requested_end_date !== null, 409, 'Tanggal keluar pengajuan tidak tersedia.');
                DB::table('tenancies')
                    ->where('kos_id', $kosId)
                    ->where('id', $request->tenancy_id)
                    ->update([
                        'end_date' => $request->requested_end_date,
                        'updated_at' => now(),
                    ]);
            }

            DB::table('tenancy_requests')
                ->where('kos_id', $kosId)
                ->where('id', $requestId)
                ->update([
                    'status' => 'approved',
                    'proposed_price' => $proposedPrice,
                    'note' => $decisionNote === '' ? null : $decisionNote,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                ]);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function list(int $kosId, ?string $status, ?int $userId = null): array
    {
        $query = DB::table('tenancy_requests as q')
            ->join('tenancies as t', function ($join): void {
                $join->on('t.id', '=', 'q.tenancy_id')->on('t.kos_id', '=', 'q.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('rooms as r', function ($join): void {
                $join->on('r.id', '=', 't.room_id')->on('r.kos_id', '=', 't.kos_id');
            })
            ->where('q.kos_id', $kosId)
            ->select([
                'q.id',
                'q.tenancy_id',
                'q.type',
                'q.requested_months',
                'q.requested_end_date',
                'q.proposed_price',
                'q.status',
                'q.note',
                'u.name as resident_name',
                'u.avatar_file',
                'r.number as room_number',
                'q.created_at',
            ]);
        if ($status !== null) {
            $query->where('q.status', $status);
        }
        if ($userId !== null) {
            $query->where('t.user_id', $userId);
        }

        return $query->orderByDesc('q.id')->limit(200)->get()
            ->map(static function (stdClass $request): array {
                $avatar = (string) ($request->avatar_file ?? '');

                return [
                    'id' => (int) $request->id,
                    'tenancy_id' => (int) $request->tenancy_id,
                    'type' => $request->type,
                    'requested_months' => $request->requested_months === null ? null : (int) $request->requested_months,
                    'requested_end_date' => $request->requested_end_date,
                    'proposed_price' => $request->proposed_price === null ? null : (int) $request->proposed_price,
                    'status' => $request->status,
                    'note' => $request->note,
                    'resident_name' => $request->resident_name,
                    'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'room_number' => (string) $request->room_number,
                    'created_at' => (string) $request->created_at,
                ];
            })
            ->all();
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function authorize(int $kosId, User $user, array $roles): void
    {
        $role = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->value('role');
        abort_if($role === null, 403, 'Kamu bukan anggota kos ini.');
        abort_unless(in_array($role, $roles, true), 403, 'Akses ditolak.');
    }
}
