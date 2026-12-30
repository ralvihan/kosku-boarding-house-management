<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class KosManagementService
{
    /**
     * @return array{kos: array<string, mixed>, role: string}
     */
    public function get(int $kosId, User $user): array
    {
        $role = $this->authorize($kosId, $user, ['owner', 'manager', 'resident']);
        $kos = DB::table('kos')->where('id', $kosId)->first([
            'id',
            'name',
            'slug',
            'description',
            'address',
            'city',
            'district',
            'village',
            'postal_code',
            'rental_periods',
            'gender_type',
            'rules',
            'facilities',
            'contact_phone',
            'latitude',
            'longitude',
            'status',
            'is_listed',
            'deactivation_requested_at',
            'deactivation_reason',
        ]);
        abort_if($kos === null, 404, 'Kos tidak ditemukan.');
        $facilities = json_decode((string) ($kos->facilities ?? ''), true);

        return [
            'kos' => [
                'id' => (int) $kos->id,
                'name' => $kos->name,
                'slug' => $kos->slug,
                'description' => $kos->description,
                'address' => $kos->address,
                'city' => $kos->city,
                'district' => $kos->district,
                'village' => $kos->village,
                'postal_code' => $kos->postal_code,
                'rental_periods' => json_decode((string) $kos->rental_periods, true) ?: ['monthly'],
                'gender_type' => $kos->gender_type,
                'rules' => $kos->rules,
                'facilities' => is_array($facilities) && array_is_list($facilities) ? $facilities : [],
                'contact_phone' => $kos->contact_phone,
                'latitude' => $kos->latitude === null ? null : (float) $kos->latitude,
                'longitude' => $kos->longitude === null ? null : (float) $kos->longitude,
                'status' => $kos->status,
                'is_listed' => (bool) $kos->is_listed,
                'deactivation_requested_at' => $kos->deactivation_requested_at,
                'deactivation_reason' => $kos->deactivation_reason,
            ],
            'role' => $role,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $facilities
     */
    public function update(int $kosId, User $user, array $input, array $facilities): void
    {
        $this->authorize($kosId, $user, ['owner']);
        abort_unless(
            ($input['latitude'] === null) === ($input['longitude'] === null),
            422,
            'Latitude dan longitude harus diisi bersama-sama.',
        );

        $normalized = [];
        $seen = [];
        foreach ($facilities as $facility) {
            $facility = trim($facility);
            $key = mb_strtolower($facility);
            if ($facility === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $normalized[] = $facility;
        }

        $updated = DB::table('kos')->where('id', $kosId)->update([
            'name' => trim($input['name']),
            'description' => $this->nullableText($input['description'] ?? null),
            'address' => trim($input['address']),
            'city' => trim($input['city']),
            'district' => $this->nullableText($input['district'] ?? null),
            'village' => $this->nullableText($input['village'] ?? null),
            'postal_code' => $input['postal_code'],
            'rental_periods' => json_encode(array_values($input['rental_periods']), JSON_THROW_ON_ERROR),
            'gender_type' => $input['gender_type'],
            'rules' => $this->nullableText($input['rules'] ?? null),
            'facilities' => $normalized === [] ? null : json_encode($normalized, JSON_THROW_ON_ERROR),
            'contact_phone' => $this->nullableText($input['contact_phone'] ?? null),
            'latitude' => $input['latitude'],
            'longitude' => $input['longitude'],
            'updated_at' => now(),
        ]);
        abort_if($updated === 0 && ! DB::table('kos')->where('id', $kosId)->exists(), 404, 'Kos tidak ditemukan.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function members(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['owner']);

        return DB::table('kos_members as member')
            ->join('users as user', 'user.id', '=', 'member.user_id')
            ->where('member.kos_id', $kosId)
            ->whereIn('member.role', ['owner', 'manager'])
            ->orderByRaw("CASE member.role WHEN 'owner' THEN 0 ELSE 1 END")
            ->orderBy('user.name')
            ->get([
                'user.id as user_id',
                'user.name',
                'user.avatar_file',
                'user.email',
                'user.phone',
                'member.role',
            ])
            ->map(static function (\stdClass $member): array {
                $avatar = (string) ($member->avatar_file ?? '');

                return [
                    'user_id' => (int) $member->user_id,
                    'name' => $member->name,
                    'avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                        ? '/api/public/avatars/'.$avatar
                        : null,
                    'email' => $member->email,
                    'phone' => $member->phone,
                    'role' => $member->role,
                ];
            })
            ->all();
    }

    public function removeManager(int $kosId, int $managerId, User $user): void
    {
        $this->authorize($kosId, $user, ['owner']);
        DB::transaction(function () use ($kosId, $managerId): void {
            $member = DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $managerId)
                ->lockForUpdate()
                ->first(['role']);
            abort_if($member === null, 404, 'Anggota tidak ditemukan.');
            abort_unless($member->role === 'manager', 409, 'Hanya pengelola yang bisa dikeluarkan dari halaman ini.');

            DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $managerId)
                ->where('role', 'manager')
                ->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $nextMonthStart = now()->startOfMonth()->addMonth()->toDateString();
        $chartStart = now()->startOfMonth()->subMonths(5)->toDateString();

        $roomsTotal = (int) DB::table('rooms')->where('kos_id', $kosId)->count();
        $roomsOccupied = (int) DB::table('tenancies')
            ->where('kos_id', $kosId)
            ->where('status', 'active')
            ->count();
        $expectedThisMonth = (int) DB::table('invoices as invoice')
            ->join('tenancies as tenancy', function ($join): void {
                $join->on('tenancy.id', '=', 'invoice.tenancy_id')
                    ->on('tenancy.kos_id', '=', 'invoice.kos_id');
            })
            ->where('invoice.kos_id', $kosId)
            ->where('tenancy.status', 'active')
            ->where('invoice.status', '!=', 'cancelled')
            ->where('invoice.period', '>=', $monthStart)
            ->where('invoice.period', '<', $nextMonthStart)
            ->sum('invoice.amount');
        $collectedThisMonth = (int) DB::table('payments')
            ->where('kos_id', $kosId)
            ->where('status', 'confirmed')
            ->where('confirmed_at', '>=', $monthStart)
            ->where('confirmed_at', '<', $nextMonthStart)
            ->sum('amount');

        $overdueCount = DB::table('invoices as invoice')
            ->join('tenancies as tenancy', function ($join): void {
                $join->on('tenancy.id', '=', 'invoice.tenancy_id')
                    ->on('tenancy.kos_id', '=', 'invoice.kos_id');
            })
            ->where('invoice.kos_id', $kosId)
            ->where('tenancy.status', 'active')
            ->whereIn('invoice.status', ['unpaid', 'pending_verification', 'partial'])
            ->whereRaw('COALESCE(invoice.promised_date, invoice.due_date) < ?', [$today])
            ->count();

        $pendingInvoices = DB::table('invoices as invoice')
            ->where('invoice.kos_id', $kosId)
            ->whereIn('invoice.status', ['unpaid', 'pending_verification', 'partial'])
            ->whereRaw(
                'invoice.amount - COALESCE((SELECT SUM(adjustment.amount) FROM invoice_adjustments adjustment WHERE adjustment.invoice_id = invoice.id AND adjustment.status = ? AND adjustment.type IN (?, ?)), 0) - COALESCE((SELECT SUM(payment.amount) FROM payments payment WHERE payment.invoice_id = invoice.id AND payment.status = ?), 0) > 0',
                ['approved', 'reduce', 'waive', 'confirmed'],
            )
            ->where(function ($query) use ($today): void {
                $query->where('invoice.status', 'partial')
                    ->orWhereRaw('COALESCE(invoice.promised_date, invoice.due_date) < ?', [$today]);
            })
            ->whereExists(function ($tenancy): void {
                $tenancy->selectRaw('1')
                    ->from('tenancies')
                    ->whereColumn('tenancies.id', 'invoice.tenancy_id')
                    ->whereColumn('tenancies.kos_id', 'invoice.kos_id')
                    ->where('tenancies.status', 'active');
            })
            ->whereNotExists(function ($payment): void {
                $payment->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.invoice_id', 'invoice.id')
                    ->whereColumn('payments.kos_id', 'invoice.kos_id')
                    ->where('payments.status', 'pending');
            })
            ->count();

        $monthly = [];
        $month = Carbon::parse($chartStart);
        for ($offset = 0; $offset < 6; $offset++) {
            $period = $month->copy()->addMonths($offset)->format('Y-m');
            $monthly[$period] = ['period' => $period, 'expected' => 0, 'collected' => 0];
        }

        $driver = DB::connection()->getDriverName();
        $invoiceMonth = $driver === 'sqlite' ? "strftime('%Y-%m', period)" : "DATE_FORMAT(period, '%Y-%m')";
        $paymentMonth = $driver === 'sqlite' ? "strftime('%Y-%m', confirmed_at)" : "DATE_FORMAT(confirmed_at, '%Y-%m')";
        $invoiceStats = DB::table('invoices')
            ->where('kos_id', $kosId)
            ->where('status', '!=', 'cancelled')
            ->where('period', '>=', $chartStart)
            ->where('period', '<', $nextMonthStart)
            ->selectRaw($invoiceMonth.' as period, SUM(amount) as total')
            ->groupBy('period')
            ->get();
        foreach ($invoiceStats as $stat) {
            if (isset($monthly[$stat->period])) {
                $monthly[$stat->period]['expected'] += (int) $stat->total;
            }
        }

        $paymentStats = DB::table('payments')
            ->where('kos_id', $kosId)
            ->where('status', 'confirmed')
            ->where('confirmed_at', '>=', $chartStart)
            ->where('confirmed_at', '<', $nextMonthStart)
            ->selectRaw($paymentMonth.' as period, SUM(amount) as total')
            ->groupBy('period')
            ->get();
        foreach ($paymentStats as $stat) {
            if (isset($monthly[$stat->period])) {
                $monthly[$stat->period]['collected'] += (int) $stat->total;
            }
        }

        return [
            'rooms_total' => $roomsTotal,
            'rooms_occupied' => $roomsOccupied,
            'expected_this_month' => $expectedThisMonth,
            'collected_this_month' => $collectedThisMonth,
            'overdue_count' => (int) $overdueCount,
            'pending_payments' => (int) DB::table('payments')->where('kos_id', $kosId)->where('status', 'pending')->count(),
            'pending_invoices' => (int) $pendingInvoices,
            'pending_adjustments' => (int) DB::table('invoice_adjustments')->where('kos_id', $kosId)->where('status', 'pending')->count(),
            'pending_requests' => (int) DB::table('tenancy_requests')->where('kos_id', $kosId)->where('status', 'pending')->count(),
            'expiring_soon' => (int) DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('status', 'active')
                ->whereNotNull('end_date')
                ->where('end_date', '<=', now()->addDays(30)->toDateString())
                ->count(),
            'monthly' => array_values($monthly),
        ];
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
        if ($role === 'resident') {
            $active = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();
            abort_unless($active, 403, 'Akses kos ini sudah berakhir.');
        }

        return (string) $role;
    }

    private function nullableText(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
