<?php

namespace App\Services;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class TenancyService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $kosId, User $user, ?string $status = null): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return $this->tenancies($kosId, null, $status);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function myTenancy(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['resident']);

        return $this->tenancies($kosId, (int) $user->id, 'active');
    }

    /**
     * @return array<int, array{name: string, room_number: string, avatar_url: string|null}>
     */
    public function residents(int $kosId, User $user): array
    {
        $role = $this->authorize($kosId, $user, ['owner', 'manager', 'resident']);
        $viewerId = (int) $user->id;

        // Semua kamar ikut tampil, termasuk yang belum berpenghuni.
        return DB::table('rooms as r')
            ->leftJoin('tenancies as t', function ($join): void {
                $join->on('t.room_id', '=', 'r.id')
                    ->on('t.kos_id', '=', 'r.kos_id')
                    ->where('t.status', '=', 'active');
            })
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where('r.kos_id', $kosId)
            ->orderBy('r.number')
            ->orderBy('u.name')
            ->get(['r.number as room_number', 't.user_id', 't.directory_hidden', 'u.name', 'u.avatar_file'])
            ->map(static function (\stdClass $resident) use ($role, $viewerId): array {
                $name = $resident->name;
                // Disensor hanya untuk sesama penghuni, dan hanya bila yang bersangkutan memilih sembunyi.
                $masked = $name !== null
                    && $role === 'resident'
                    && (bool) $resident->directory_hidden
                    && (int) $resident->user_id !== $viewerId;
                if ($masked) {
                    $name = collect(preg_split('/\s+/', trim($name)) ?: [])
                        ->filter()
                        ->map(static fn (string $part): string => mb_substr($part, 0, 1).str_repeat('*', max(3, mb_strlen($part) - 1)))
                        ->implode(' ');
                }

                $avatar = (string) ($resident->avatar_file ?? '');

                return [
                    'name' => $name,
                    'room_number' => (string) $resident->room_number,
                    'avatar_url' => ! $masked && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                ];
            })
            ->all();
    }

    public function create(
        int $kosId,
        User $user,
        int $roomId,
        string $residentEmail,
        string $date,
        string $leaseType,
        int $months,
        int $dueDay,
        ?int $monthlyPrice,
        int $depositAmount,
        string $cycle = 'monthly',
    ): int {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $startDate = $this->parseDate($date);
        $endDate = null;
        // Harian/mingguan selalu berjangka. $months = jumlah hari, minggu, bulan, atau tahun sesuai $cycle.
        $short = in_array($cycle, ['daily', 'weekly'], true);
        if ($short) {
            $leaseType = 'fixed';
        }
        if ($leaseType === 'fixed') {
            abort_unless($months >= 1 && $months <= 60, 422, 'Durasi kontrak harus 1-60.');
            $unit = ['daily' => 'days', 'weekly' => 'weeks', 'monthly' => 'months', 'yearly' => 'years'][$cycle];
            $endDate = $startDate->modify('+'.$months.' '.$unit)->format('Y-m-d');
        }
        $quantity = $short ? $months : 1;

        return DB::transaction(function () use (
            $kosId,
            $roomId,
            $residentEmail,
            $startDate,
            $leaseType,
            $dueDay,
            $monthlyPrice,
            $depositAmount,
            $endDate,
            $cycle,
            $short,
            $quantity,
        ): int {
            $resident = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($residentEmail))])
                ->first(['id']);
            abort_if($resident === null, 404, 'Email itu belum punya akun, minta penghuni daftar dulu.');

            $room = DB::table('rooms as r')
                ->join('room_types as rt', function ($join): void {
                    $join->on('rt.id', '=', 'r.room_type_id')->on('rt.kos_id', '=', 'r.kos_id');
                })
                ->where('r.id', $roomId)
                ->where('r.kos_id', $kosId)
                ->lockForUpdate()
                ->first(['r.status', "rt.price_{$cycle} as price"]);
            abort_if($room === null, 404, 'Kamar tidak ditemukan.');
            abort_unless($room->status === 'available', 409, 'Kamar tidak tersedia.');

            $activeTenancy = DB::table('tenancies')
                ->where('room_id', $roomId)
                ->where('kos_id', $kosId)
                ->where('status', 'active')
                ->exists();
            abort_if($activeTenancy, 409, 'Kamar sudah punya penghuni aktif.');

            $offered = json_decode((string) DB::table('kos')->where('id', $kosId)->value('rental_periods'), true) ?: ['monthly'];
            abort_unless(in_array($cycle, $offered, true), 422, 'Periode sewa ini tidak disediakan kos.');
            $price = $monthlyPrice ?? (int) $room->price;
            abort_unless($price > 0, 422, 'Isi harga untuk periode sewa ini di tipe kamar.');
            $membership = DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $resident->id)
                ->value('role');
            if ($membership === null) {
                DB::table('kos_members')->insert([
                    'kos_id' => $kosId,
                    'user_id' => $resident->id,
                    'role' => 'resident',
                    'created_at' => now(),
                ]);
            } else {
                abort_unless($membership === 'resident', 409, 'Pengguna ini sudah menjadi pemilik atau pengelola kos.');
            }

            try {
                $tenancyId = (int) DB::table('tenancies')->insertGetId([
                    'kos_id' => $kosId,
                    'room_id' => $roomId,
                    'user_id' => $resident->id,
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate,
                    'lease_type' => $leaseType,
                    'due_day' => $dueDay,
                    'monthly_price' => $price,
                    'billing_cycle' => $cycle,
                    'deposit_amount' => $depositAmount,
                    'deposit_status' => $depositAmount > 0 ? 'held' : 'none',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                abort(409, 'Kamar sudah punya penghuni aktif.');
            }

            DB::table('rooms')->where('id', $roomId)->where('kos_id', $kosId)
                ->update(['status' => 'occupied']);
            DB::table('invoices')->insert([
                'kos_id' => $kosId,
                'tenancy_id' => $tenancyId,
                'period' => $startDate->format($short ? 'Y-m-d' : 'Y-m-01'),
                'amount' => $price * $quantity,
                'due_date' => $startDate->format('Y-m-d'),
                'created_at' => now(),
            ]);

            return $tenancyId;
        });
    }

    /**
     * @return array{outstanding_invoices: int, access_revoked: bool}
     */
    public function end(int $kosId, int $tenancyId, User $user, ?string $depositStatus): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        return DB::transaction(function () use ($kosId, $tenancyId, $depositStatus): array {
            $tenancy = DB::table('tenancies')
                ->where('id', $tenancyId)
                ->where('kos_id', $kosId)
                ->lockForUpdate()
                ->first(['status', 'room_id', 'user_id', 'deposit_amount', 'end_date', 'billing_cycle']);
            abort_if($tenancy === null, 404, 'Sewa tidak ditemukan.');
            abort_unless($tenancy->status === 'active', 409, 'Sewa ini sudah tidak aktif.');

            $deposit = (int) $tenancy->deposit_amount;
            if ($deposit > 0) {
                abort_unless(in_array($depositStatus, ['refunded', 'forfeited'], true), 422, 'Tentukan apakah deposit dikembalikan atau hangus.');
            }
            $today = now()->toDateString();
            $endDate = $tenancy->end_date !== null && $tenancy->end_date <= $today
                ? $tenancy->end_date
                : $today;

            DB::table('tenancies')->where('id', $tenancyId)->where('kos_id', $kosId)->update([
                'status' => 'ended',
                'deposit_status' => $deposit > 0 ? $depositStatus : 'none',
                'end_date' => $endDate,
                'updated_at' => now(),
            ]);
            DB::table('rooms')->where('id', $tenancy->room_id)->where('kos_id', $kosId)
                ->where('status', 'occupied')
                ->update(['status' => 'available']);
            // Tagihan harian/mingguan adalah satu tagihan untuk seluruh masa inap, jangan dibatalkan otomatis.
            if (! in_array($tenancy->billing_cycle, ['daily', 'weekly'], true)) {
                DB::table('invoices')->where('tenancy_id', $tenancyId)->where('kos_id', $kosId)
                    ->where('status', 'unpaid')
                    ->where('period', '>', now()->startOfMonth()->toDateString())
                    ->update(['status' => 'cancelled']);
            }

            $activeTenancies = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $tenancy->user_id)
                ->where('status', 'active')
                ->count();
            $accessRevoked = false;
            if ($activeTenancies === 0) {
                $accessRevoked = DB::table('kos_members')
                    ->where('kos_id', $kosId)
                    ->where('user_id', $tenancy->user_id)
                    ->where('role', 'resident')
                    ->delete() > 0;
            }

            $outstandingInvoices = DB::table('invoices')
                ->where('tenancy_id', $tenancyId)
                ->where('kos_id', $kosId)
                ->whereIn('status', ['unpaid', 'pending_verification', 'partial'])
                ->count();

            return [
                'outstanding_invoices' => $outstandingInvoices,
                'access_revoked' => $accessRevoked,
            ];
        });
    }

    public function revokeAccess(int $kosId, int $tenancyId, User $user): void
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);

        DB::transaction(function () use ($kosId, $tenancyId): void {
            $tenancy = DB::table('tenancies')
                ->where('id', $tenancyId)
                ->where('kos_id', $kosId)
                ->lockForUpdate()
                ->first(['user_id', 'status']);
            abort_if($tenancy === null, 404, 'Riwayat sewa tidak ditemukan.');
            abort_unless($tenancy->status === 'ended', 409, 'Akses hanya bisa dicabut setelah sewa berakhir.');

            $activeTenancies = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $tenancy->user_id)
                ->where('status', 'active')
                ->exists();
            abort_if($activeTenancies, 409, 'Penghuni masih memiliki sewa aktif di kos ini.');

            $removed = DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $tenancy->user_id)
                ->where('role', 'resident')
                ->delete();
            abort_if($removed === 0, 404, 'Akses penghuni sudah dicabut.');
        });
    }

    public function setDirectoryVisibility(int $kosId, User $user, bool $hidden): void
    {
        $this->authorize($kosId, $user, ['resident']);
        $activeTenancy = DB::table('tenancies')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();
        abort_unless($activeTenancy, 404, 'Sewa aktif tidak ditemukan.');

        DB::table('tenancies')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->update(['directory_hidden' => $hidden]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tenancies(int $kosId, ?int $userId, ?string $status): array
    {
        $query = DB::table('tenancies as t')
            ->join('rooms as r', function ($join): void {
                $join->on('r.id', '=', 't.room_id')->on('r.kos_id', '=', 't.kos_id');
            })
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('t.kos_id', $kosId);
        if ($userId !== null) {
            $query->where('t.user_id', $userId);
        }
        if ($status !== null) {
            $query->where('t.status', $status);
        }

        return $query->select([
            't.id',
            't.room_id',
            'r.number as room_number',
            'rt.name as room_type_name',
            't.user_id',
            'u.name as resident_name',
            'u.avatar_file as resident_avatar_file',
            'u.email as resident_email',
            'u.phone as resident_phone',
            't.start_date',
            't.end_date',
            't.lease_type',
            't.due_day',
            't.monthly_price',
            't.billing_cycle',
            't.deposit_amount',
            't.deposit_status',
            't.status',
            't.directory_hidden',
        ])
            ->orderByRaw("CASE t.status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->orderBy('r.number')
            ->get()
            ->map(static function (\stdClass $tenancy): array {
                $avatar = (string) ($tenancy->resident_avatar_file ?? '');
                $endDate = $tenancy->end_date;
                $daysLeft = null;
                if ($endDate !== null) {
                    $daysLeft = (int) (new DateTimeImmutable(now()->toDateString()))
                        ->diff(new DateTimeImmutable($endDate))
                        ->format('%r%a');
                }

                return [
                    'id' => (int) $tenancy->id,
                    'room_id' => (int) $tenancy->room_id,
                    'room_number' => (string) $tenancy->room_number,
                    'room_type_name' => $tenancy->room_type_name,
                    'user_id' => (int) $tenancy->user_id,
                    'resident_name' => $tenancy->resident_name,
                    'resident_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'resident_email' => $tenancy->resident_email,
                    'resident_phone' => $tenancy->resident_phone,
                    'start_date' => (string) $tenancy->start_date,
                    'end_date' => $endDate,
                    'days_left' => $daysLeft,
                    'lease_type' => $tenancy->lease_type,
                    'due_day' => (int) $tenancy->due_day,
                    'monthly_price' => (int) $tenancy->monthly_price,
                    'billing_cycle' => $tenancy->billing_cycle,
                    'deposit_amount' => (int) $tenancy->deposit_amount,
                    'deposit_status' => $tenancy->deposit_status,
                    'status' => $tenancy->status,
                    'directory_hidden' => (bool) $tenancy->directory_hidden,
                ];
            })
            ->all();
    }

    /**
     * @param  array<int, string>  $roles
     */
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

    private function parseDate(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        abort_unless(
            $parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)),
            422,
            'Tanggal mulai tidak valid.',
        );

        return $parsed;
    }
}
