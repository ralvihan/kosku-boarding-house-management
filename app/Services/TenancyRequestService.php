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

    /**
     * Kamar kosong per tipe, termasuk tipe yang sedang ditempati.
     *
     * @return array<int, object>
     */
    public function roomOptions(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['resident']);
        $tenancy = DB::table('tenancies as t')->join('rooms as r', 'r.id', '=', 't.room_id')
            ->where('t.kos_id', $kosId)->where('t.user_id', $user->id)->where('t.status', 'active')
            ->first(['r.room_type_id', 't.billing_cycle']);
        if ($tenancy === null) {
            return [];
        }

        // Sewa non-bulanan hanya boleh pindah nomor kamar di tipe yang sama.
        return DB::table('rooms as r')->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('r.kos_id', $kosId)->where('r.status', 'available')
            ->when($tenancy->billing_cycle !== 'monthly', fn ($q) => $q->where('r.room_type_id', $tenancy->room_type_id))
            ->orderBy('rt.name')->orderBy('r.number')
            ->get(['r.id', 'r.number', 'rt.id as type_id', 'rt.name as type_name', 'rt.price_monthly'])
            ->map(function (stdClass $room) use ($tenancy): stdClass {
                $room->same_type = (int) $room->type_id === (int) $tenancy->room_type_id;

                return $room;
            })->all();
    }

    public function create(
        int $kosId,
        User $user,
        string $type,
        ?int $months,
        ?string $endDate,
        NotificationService $notifications,
        ?int $targetRoomId = null,
    ): int {
        $this->authorize($kosId, $user, ['resident']);

        return DB::transaction(function () use ($kosId, $user, $type, $months, $endDate, $notifications, $targetRoomId): int {
            $tenancy = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id', 'lease_type', 'billing_cycle', 'room_id']);
            abort_if($tenancy === null, 404, 'Kamu tidak punya sewa aktif di kos ini.');

            $requestedMonths = null;
            $requestedEndDate = null;
            $targetTypeId = null;
            if ($type === 'renew') {
                abort_if($type === 'renew' && $tenancy->billing_cycle !== 'monthly', 422, 'Perpanjangan hanya untuk sewa bulanan. Hubungi pemilik untuk membuat sewa baru.');
                abort_unless($tenancy->lease_type === 'fixed', 422, 'Sewa bulanan lanjut otomatis, tidak perlu diperpanjang.');
                abort_unless($months !== null && $months >= 1 && $months <= 24, 422, 'Durasi perpanjangan harus 1–24 bulan.');
                $requestedMonths = $months;
            } elseif ($type === 'move') {
                $room = DB::table('rooms')->where('kos_id', $kosId)->where('id', $targetRoomId)->first(['id', 'status', 'room_type_id']);
                abort_if($room === null || (int) $room->id === (int) $tenancy->room_id, 422, 'Pilih kamar tujuan yang berbeda.');
                abort_unless($room->status === 'available', 409, 'Kamar itu sudah tidak tersedia.');
                $currentType = DB::table('rooms')->where('id', $tenancy->room_id)->value('room_type_id');
                abort_if((int) $room->room_type_id !== (int) $currentType && $tenancy->billing_cycle !== 'monthly', 422, 'Pindah tipe kamar hanya untuk sewa bulanan.');
                $targetTypeId = (int) $room->room_type_id;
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
                'target_room_type_id' => $targetTypeId,
                'target_room_id' => $type === 'move' ? $targetRoomId : null,
                'requested_by' => $user->id,
                'status' => 'pending',
                'created_at' => now(),
            ]);
            $notifications->notifyKosStaff(
                $kosId,
                $user->id,
                'request',
                'Pengajuan menunggu persetujuan',
                $user->name.' mengajukan '.match ($type) {
                    'move' => 'pindah ke kamar '.DB::table('rooms')->where('id', $targetRoomId)->value('number'),
                    'renew' => "perpanjangan {$requestedMonths} bulan",
                    default => 'keluar kos tanggal '.Carbon::parse($requestedEndDate)->locale('id')->translatedFormat('j F Y'),
                }.'. Buka untuk menyetujui atau menolak.',
                '/kos/'.$kosId.'/approvals/request/'.$requestId,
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
        ?int $roomId = null,
    ): void {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        DB::transaction(function () use ($kosId, $requestId, $user, $approve, $proposedPrice, $note, $override, $roomId): void {
            $request = DB::table('tenancy_requests')
                ->where('kos_id', $kosId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first(['tenancy_id', 'type', 'requested_months', 'requested_end_date', 'target_room_type_id', 'status']);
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
                ->first(['status', 'lease_type', 'end_date', 'monthly_price', 'room_id']);
            abort_if($tenancy === null, 404, 'Data sewa tidak ditemukan.');
            abort_unless($tenancy->status === 'active', 409, 'Sewa ini sudah tidak aktif.');

            if ($request->type === 'move') {
                $room = DB::table('rooms')->where('kos_id', $kosId)->where('id', $roomId)->lockForUpdate()->first(['id', 'number', 'status', 'room_type_id']);
                abort_unless($room !== null && (int) $room->room_type_id === (int) $request->target_room_type_id, 422, 'Pilih kamar dengan tipe yang diminta.');
                abort_unless($room->status === 'available', 409, 'Kamar tidak tersedia.');
                $sameType = (int) DB::table('rooms')->where('id', $tenancy->room_id)->value('room_type_id') === (int) $room->room_type_id;
                // Pindah nomor di tipe yang sama tidak mengubah harga sewa.
                $price = $proposedPrice ?? ($sameType
                    ? (int) $tenancy->monthly_price
                    : (int) DB::table('room_types')->where('id', $room->room_type_id)->value('price_monthly'));
                abort_unless($price >= 1, 422, 'Harga kamar tujuan belum diisi.');
                $oldNumber = DB::table('rooms')->where('id', $tenancy->room_id)->value('number');

                // Sewanya tetap sama, jadi tagihan dan pembayaran lama tidak hilang.
                DB::table('tenancies')->where('kos_id', $kosId)->where('id', $request->tenancy_id)
                    ->update(['room_id' => $room->id, 'monthly_price' => $price, 'updated_at' => now()]);
                DB::table('rooms')->where('kos_id', $kosId)->where('id', $tenancy->room_id)->update(['status' => 'available']);
                DB::table('rooms')->where('kos_id', $kosId)->where('id', $room->id)->update(['status' => 'occupied']);

                // Hanya tagihan bulan depan dan seterusnya yang belum disentuh yang ikut harga baru.
                if ($price !== (int) $tenancy->monthly_price) DB::table('invoices')->where('kos_id', $kosId)->where('tenancy_id', $request->tenancy_id)
                    ->where('status', 'unpaid')->where('period', '>', now()->startOfMonth()->toDateString())
                    ->whereNotIn('id', DB::table('invoice_adjustments')->where('kos_id', $kosId)->select('invoice_id'))
                    ->whereNotIn('id', DB::table('payments')->where('kos_id', $kosId)->select('invoice_id'))
                    ->update(['amount' => $price]);

                DB::table('tenancy_requests')->where('id', $requestId)
                    ->update(['from_room_number' => $oldNumber, 'to_room_number' => $room->number]);
                DB::table('tenancy_requests')->where('id', $requestId)->update(['status' => 'approved']);
                app(RoomCompetitionService::class)->rejectOthers($kosId, (int) $room->id, app(NotificationService::class));
                $proposedPrice = $price;
            } elseif ($request->type === 'renew') {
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
                'q.target_room_type_id',
                'q.target_room_id',
                'q.from_room_number',
                'q.to_room_number',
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
                    'target_room_id' => $request->target_room_id === null ? null : (int) $request->target_room_id,
                    'target_room_number' => $request->target_room_id === null ? null
                        : DB::table('rooms')->where('id', $request->target_room_id)->value('number'),
                    'from_room_number' => $request->from_room_number,
                    'to_room_number' => $request->to_room_number,
                    'target_type_name' => $request->target_room_type_id === null ? null
                        : DB::table('room_types')->where('id', $request->target_room_type_id)->value('name'),
                    'target_rooms' => $request->target_room_type_id === null || $request->status !== 'pending' ? []
                        : DB::table('rooms')->where('room_type_id', $request->target_room_type_id)->where('status', 'available')
                            ->orderBy('number')->get(['id', 'number'])->all(),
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
