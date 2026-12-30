<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KosRegistrationService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function memberships(User $user): array
    {
        return DB::table('kos_members as km')
            ->join('kos as k', 'k.id', '=', 'km.kos_id')
            ->where('km.user_id', $user->id)
            ->where(function ($query): void {
                $query->whereIn('km.role', ['owner', 'manager'])
                    ->orWhereExists(function ($tenancies): void {
                        $tenancies->selectRaw('1')
                            ->from('tenancies as t')
                            ->whereColumn('t.kos_id', 'km.kos_id')
                            ->whereColumn('t.user_id', 'km.user_id')
                            ->where('t.status', 'active');
                    });
            })
            ->where(function ($query): void {
                $query->where('k.status', '!=', 'inactive')->orWhere('km.role', 'resident');
            })
            ->orderBy('k.name')
            ->select(['k.id', 'k.name', 'k.city', 'k.district', 'k.status', 'k.deactivation_requested_at', 'k.gender_type', 'km.role'])
            ->selectSub(DB::table('rooms')->selectRaw('COUNT(*)')->whereColumn('rooms.kos_id', 'k.id')->where('rooms.status', 'occupied'), 'occupied_count')
            ->selectSub(DB::table('rooms')->selectRaw('COUNT(*)')->whereColumn('rooms.kos_id', 'k.id'), 'rooms_count')
            ->selectSub(DB::table('kos_photos')->select('file_name')->whereColumn('kos_photos.kos_id', 'k.id')
                ->orderBy('sort_order')->orderBy('id')->limit(1), 'photo_file')
            ->selectSub(DB::table('kos_photos')->select('url')->whereColumn('kos_photos.kos_id', 'k.id')
                ->orderBy('sort_order')->orderBy('id')->limit(1), 'photo_link')
            ->get()
            ->map(static function (\stdClass $membership) use ($user): array {
                return [
                    'id' => (int) $membership->id,
                    'name' => $membership->name,
                    'city' => $membership->city,
                    'district' => $membership->district,
                    'rooms_count' => (int) $membership->rooms_count,
                    'occupied_count' => (int) $membership->occupied_count,
                    'gender_type' => $membership->gender_type,
                    'photo_url' => $membership->photo_file
                        ? '/api/public/kos-photos/'.$membership->photo_file
                        : $membership->photo_link,
                    'status' => $membership->deactivation_requested_at && $membership->role === 'owner' ? 'deactivation' : $membership->status,
                    'role' => $membership->role,
                    'alert_count' => array_sum(app(KosBadgeService::class)->counts((int) $membership->id, $user->id, $membership->role)),
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function requests(User $user): array
    {
        return DB::table('kos_registration_requests as kr')
            ->join('kos as k', 'k.id', '=', 'kr.kos_id')
            ->where('kr.applicant_id', $user->id)
            ->orderByDesc('kr.id')
            ->get(['kr.id', 'k.name as kos_name', 'k.city', 'kr.status', 'kr.review_note'])
            ->map(static fn (\stdClass $request): array => [
                'id' => (int) $request->id,
                'kos_name' => $request->kos_name,
                'city' => $request->city,
                'status' => $request->status,
                'review_note' => $request->review_note,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pendingRequests(): array
    {
        return DB::table('kos_registration_requests as kr')
            ->join('kos as k', 'k.id', '=', 'kr.kos_id')
            ->join('users as u', 'u.id', '=', 'kr.applicant_id')
            ->where('kr.status', 'pending')
            ->orderBy('kr.created_at')
            ->orderBy('kr.id')
            ->get([
                'kr.id',
                'k.id as kos_id',
                'k.name as kos_name',
                'k.city',
                'k.address',
                'k.description',
                'k.gender_type',
                'k.contact_phone',
                'k.latitude',
                'k.longitude',
                'kr.applicant_id',
                'u.name as applicant',
                'u.email',
                'u.avatar_file',
                'kr.created_at',
            ])
            ->map(static fn (\stdClass $request): array => [
                'id' => (int) $request->id,
                'kos_id' => (int) $request->kos_id,
                'kos_name' => $request->kos_name,
                'city' => $request->city,
                'address' => $request->address,
                'description' => $request->description,
                'gender_type' => $request->gender_type,
                'contact_phone' => $request->contact_phone,
                'latitude' => $request->latitude === null ? null : (float) $request->latitude,
                'longitude' => $request->longitude === null ? null : (float) $request->longitude,
                'applicant_id' => (int) $request->applicant_id,
                'applicant' => $request->applicant,
                'email' => $request->email,
                'applicant_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) $request->avatar_file) === 1 ? '/api/public/avatars/'.$request->avatar_file : null,
                'created_at' => $request->created_at,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function platformKosList(User $admin): array
    {
        abort_unless($admin->is_super_admin, 403, 'Akses khusus admin platform.');

        return DB::table('kos as k')
            ->leftJoin('kos_members as km', function ($join): void {
                $join->on('km.kos_id', '=', 'k.id')
                    ->where('km.role', '=', 'owner');
            })
            ->leftJoin('users as owner', 'owner.id', '=', 'km.user_id')
            ->leftJoin('kos_registration_requests as registration_request', 'registration_request.kos_id', '=', 'k.id')
            ->leftJoin('users as applicant', 'applicant.id', '=', 'registration_request.applicant_id')
            ->orderByDesc('k.created_at')
            ->orderByDesc('k.id')
            ->select([
                'k.id',
                'k.name',
                'k.slug',
                'k.address',
                'k.city',
                'k.district',
                'k.description',
                'k.gender_type',
                'k.contact_phone',
                'k.latitude',
                'k.longitude',
                'k.status',
                'k.deactivation_requested_at',
                'k.is_listed',
                'k.created_at',
            ])
            ->selectRaw('COALESCE(owner.name, applicant.name, \'\') as contact_name')
            ->selectRaw('CASE WHEN owner.id IS NULL THEN applicant.avatar_file ELSE owner.avatar_file END as contact_avatar_file')
            ->selectRaw('COALESCE(owner.email, applicant.email, \'\') as contact_email')
            ->selectRaw(
                "EXISTS(SELECT 1 FROM kos_promotions promotion
                    WHERE promotion.kos_id = k.id
                      AND promotion.status = 'approved'
                      AND promotion.paused_at IS NULL
                      AND promotion.expires_at > ?) as is_featured",
                [now()],
            )
            ->get()
            ->map(static fn (\stdClass $kos): array => [
                'id' => (int) $kos->id,
                'name' => $kos->name,
                'slug' => $kos->slug,
                'address' => $kos->address,
                'city' => $kos->city,
                'district' => $kos->district,
                'description' => $kos->description,
                'gender_type' => $kos->gender_type,
                'contact_phone' => $kos->contact_phone,
                'latitude' => $kos->latitude === null ? null : (float) $kos->latitude,
                'longitude' => $kos->longitude === null ? null : (float) $kos->longitude,
                'status' => $kos->status,
                'deactivation_requested_at' => $kos->deactivation_requested_at,
                'is_listed' => (bool) $kos->is_listed,
                'is_featured' => (bool) $kos->is_featured,
                'contact_name' => $kos->contact_name,
                'contact_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) ($kos->contact_avatar_file)) === 1 ? '/api/public/avatars/'.$kos->contact_avatar_file : null,
                'contact_email' => $kos->contact_email,
                'created_at' => (string) $kos->created_at,
            ])
            ->all();
    }

    /**
     * Data publik dan pengelolaan saja. Pendapatan, tagihan, dan data penghuni sengaja tidak diambil.
     *
     * @return array<string, mixed>
     */
    public function platformKosDetail(int $kosId): array
    {
        $kos = DB::table('kos')->where('id', $kosId)->first();
        abort_if($kos === null, 404, 'Kos tidak ditemukan.');
        $request = DB::table('kos_registration_requests as r')
            ->join('users as u', 'u.id', '=', 'r.applicant_id')
            ->where('r.kos_id', $kosId)
            ->orderByDesc('r.id')
            ->first(['r.id as request_id', 'r.status as request_status', 'u.name', 'u.email', 'u.phone', 'r.review_note', 'r.created_at', 'r.reviewed_at']);
        $list = static fn (?string $json): array => json_decode((string) $json, true) ?: [];

        return [
            'id' => (int) $kos->id,
            'name' => $kos->name,
            'slug' => $kos->slug,
            'status' => $kos->status,
            'status_note' => $kos->status_note,
            'deactivation_requested_at' => $kos->deactivation_requested_at,
            'deactivation_reason' => $kos->deactivation_reason,
            'is_listed' => (bool) $kos->is_listed,
            'gender_type' => $kos->gender_type,
            'description' => $kos->description,
            'address' => $kos->address,
            'village' => $kos->village,
            'district' => $kos->district,
            'city' => $kos->city,
            'postal_code' => $kos->postal_code,
            'contact_phone' => $kos->contact_phone,
            'latitude' => $kos->latitude === null ? null : (float) $kos->latitude,
            'longitude' => $kos->longitude === null ? null : (float) $kos->longitude,
            'facilities' => $list($kos->facilities),
            'rules' => array_values(array_filter(array_map('trim', explode("\n", (string) $kos->rules)))),
            'rental_periods' => $list($kos->rental_periods) ?: ['monthly'],
            'created_at' => (string) $kos->created_at,
            'applicant' => $request === null ? null : (array) $request,
            'members' => DB::table('kos_members as m')
                ->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.kos_id', $kosId)
                ->whereIn('m.role', ['owner', 'manager'])
                ->orderByRaw("CASE m.role WHEN 'owner' THEN 0 ELSE 1 END")
                ->get(['u.id', 'u.name', 'u.email', 'u.phone', 'm.role'])
                ->all(),
            'photos' => DB::table('kos_photos')->where('kos_id', $kosId)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'file_name', 'url'])
                ->map(fn ($photo) => [
                    'id' => (int) $photo->id,
                    'url' => $photo->file_name ? '/api/public/kos-photos/'.$photo->file_name : (string) $photo->url,
                ])->all(),
            'room_types' => DB::table('room_types as t')->where('t.kos_id', $kosId)->orderBy('t.price_monthly')
                ->select(['t.id', 't.name', 't.size_m2', 't.price_daily', 't.price_weekly', 't.price_monthly', 't.price_yearly'])
                ->selectSub(DB::table('rooms')->selectRaw('COUNT(*)')->whereColumn('rooms.room_type_id', 't.id'), 'rooms')
                ->selectSub(DB::table('rooms')->selectRaw('COUNT(*)')->whereColumn('rooms.room_type_id', 't.id')->where('rooms.status', 'occupied'), 'occupied')
                ->get()->all(),
        ];
    }

    public function setKosStatus(int $kosId, string $status, ?string $note): void
    {
        $from = match ($status) {
            'suspended' => ['verified'],
            'inactive' => ['verified', 'suspended'],
            default => ['suspended', 'inactive'],
        };
        $updated = DB::table('kos')->where('id', $kosId)->whereIn('status', $from)->update([
            'status' => $status,
            'status_note' => $status === 'verified' ? null : $note,
            ...($status === 'suspended' ? ['suspended_at' => now()] : []),
            'deactivation_requested_at' => null,
            'deactivation_reason' => null,
            'is_listed' => $status === 'verified',
            'updated_at' => now(),
        ]);
        abort_if($updated === 0, 409, 'Status kos sudah berubah. Muat ulang halaman.');
    }

    public function requestDeactivation(int $kosId, User $user, string $reason): void
    {
        $this->authorizeOwner($kosId, $user);
        $updated = DB::table('kos')->where('id', $kosId)->whereIn('status', ['verified', 'suspended'])->whereNull('deactivation_requested_at')->update([
            'deactivation_requested_at' => now(),
            'deactivation_reason' => $reason,
            'updated_at' => now(),
        ]);
        abort_if($updated === 0, 409, 'Kos ini tidak bisa diajukan nonaktif atau sudah diajukan.');
    }

    public function cancelDeactivation(int $kosId, User $user): void
    {
        $this->authorizeOwner($kosId, $user);
        $this->clearDeactivation($kosId);
    }

    public function decideDeactivation(int $kosId, bool $approve): void
    {
        if (! $approve) {
            $this->clearDeactivation($kosId);

            return;
        }

        $reason = DB::table('kos')->where('id', $kosId)->whereNotNull('deactivation_requested_at')->value('deactivation_reason');
        abort_if($reason === null, 409, 'Pengajuan nonaktif sudah tidak ada. Muat ulang halaman.');
        $this->setKosStatus($kosId, 'inactive', $reason);
    }

    public function deactivationCount(): int
    {
        return DB::table('kos')->whereNotNull('deactivation_requested_at')->count();
    }

    private function clearDeactivation(int $kosId): void
    {
        $updated = DB::table('kos')->where('id', $kosId)->whereNotNull('deactivation_requested_at')->update([
            'deactivation_requested_at' => null,
            'deactivation_reason' => null,
            'updated_at' => now(),
        ]);
        abort_if($updated === 0, 409, 'Pengajuan nonaktif sudah tidak ada. Muat ulang halaman.');
    }

    /** @return array<string, mixed> */
    public function platformOverview(): array
    {
        $byStatus = DB::table('kos')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $start = now()->startOfMonth()->subMonths(5);
        $months = DB::table('kos')->where('created_at', '>=', $start)->pluck('created_at')
            ->countBy(fn ($date) => substr((string) $date, 0, 7));

        return [
            'status' => [
                'verified' => (int) ($byStatus['verified'] ?? 0),
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0),
                'suspended' => (int) ($byStatus['suspended'] ?? 0),
                'inactive' => (int) ($byStatus['inactive'] ?? 0),
            ],
            'users' => DB::table('users')->count(),
            'residents' => DB::table('tenancies')->where('status', 'active')->count(),
            'rooms' => DB::table('rooms')->count(),
            'rooms_free' => DB::table('rooms')->where('status', 'available')->count(),
            'pending_promotions' => DB::table('kos_promotions')->where('status', 'pending')->count(),
            'months' => collect(range(0, 5))->map(function (int $i) use ($start, $months): array {
                $month = $start->copy()->addMonths($i);

                return ['label' => $month->format('m/Y'), 'total' => (int) ($months[$month->format('Y-m')] ?? 0)];
            })->all(),
            'cities' => DB::table('kos')->where('status', 'verified')->selectRaw('city, COUNT(*) as total')
                ->groupBy('city')->orderByDesc('total')->limit(5)->get()->all(),
            'latest' => DB::table('kos')->orderByDesc('id')->limit(5)->get(['id', 'name', 'city', 'status'])->all(),
        ];
    }

    public function pendingAdminActionCount(User $admin): int
    {
        abort_unless($admin->is_super_admin, 403, 'Akses khusus admin platform.');

        return DB::table('kos_registration_requests')->where('status', 'pending')->count()
            + DB::table('kos_promotions')->where('status', 'pending')->count()
            + $this->openAppealCount()
            + $this->deactivationCount();
    }

    public function openAppealCount(): int
    {
        $appeals = app(AppealService::class);

        return DB::table('kos_registration_requests')
            ->whereIn('id', DB::table('kos_appeal_messages')->select('request_id'))
            ->get()
            ->filter(static function (\stdClass $request) use ($appeals): bool {
                $state = $appeals->state($request);

                return $state['open'] && $state['has_messages'];
            })
            ->count();
    }

    public function decideRegistration(User $admin, int $requestId, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($admin, $requestId, $approve, $note): void {
            $request = DB::table('kos_registration_requests')
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first(['kos_id', 'applicant_id', 'status']);
            abort_if($request === null, 404, 'Pengajuan kos tidak ditemukan.');
            abort_unless($request->status === 'pending', 409, 'Pengajuan kos ini sudah diputuskan.');
            abort_unless((int) $request->applicant_id !== $admin->id, 403, 'Pengajuan sendiri tidak dapat diputuskan.');

            if ($approve) {
                DB::table('kos_members')->insert([
                    'kos_id' => $request->kos_id,
                    'user_id' => $request->applicant_id,
                    'role' => 'owner',
                    'created_at' => now(),
                ]);
            }

            DB::table('kos_registration_requests')->where('id', $requestId)->update([
                'status' => $approve ? 'approved' : 'rejected',
                'review_note' => $note === '' ? null : $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            DB::table('kos')->where('id', $request->kos_id)->update([
                'status' => $approve ? 'verified' : 'rejected',
                'is_listed' => $approve,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $facilities
     */
    public function createKos(
        User $user,
        array $input,
        array $facilities,
        NotificationService $notifications,
    ): int {
        abort_if(
            ($input['latitude'] === null) !== ($input['longitude'] === null),
            422,
            'Latitude dan longitude harus diisi bersama-sama.',
        );

        $normalizedFacilities = [];
        $seen = [];
        foreach ($facilities as $facility) {
            $facility = trim($facility);
            $key = mb_strtolower($facility);
            if ($facility === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalizedFacilities[] = $facility;
        }

        $baseSlug = rtrim(Str::limit(Str::slug($input['name']), 60, ''), '-');
        $baseSlug = $baseSlug === '' ? 'kos' : $baseSlug;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $slug = $baseSlug.'-'.bin2hex(random_bytes(3));

            try {
                return DB::transaction(function () use ($user, $input, $normalizedFacilities, $slug, $notifications): int {
                    $kosId = (int) DB::table('kos')->insertGetId([
                        'name' => $input['name'],
                        'slug' => $slug,
                        'description' => $this->nullableText($input['description'] ?? ''),
                        'address' => $input['address'],
                        'city' => $input['city'],
                        'district' => $this->nullableText($input['district'] ?? ''),
                        'village' => $this->nullableText($input['village'] ?? ''),
                        'postal_code' => $input['postal_code'],
                        'rental_periods' => json_encode(array_values($input['rental_periods']), JSON_THROW_ON_ERROR),
                        'latitude' => $input['latitude'],
                        'longitude' => $input['longitude'],
                        'gender_type' => $input['gender_type'],
                        'rules' => $this->nullableText($input['rules'] ?? ''),
                        'contact_phone' => $this->nullableText($input['contact_phone'] ?? ''),
                        'facilities' => $normalizedFacilities === [] ? null : json_encode($normalizedFacilities, JSON_THROW_ON_ERROR),
                        'status' => 'pending',
                        'is_listed' => false,
                        'is_featured' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('kos_registration_requests')->insert([
                        'kos_id' => $kosId,
                        'applicant_id' => $user->id,
                        'status' => 'pending',
                        'created_at' => now(),
                    ]);
                    $notifications->notifySuperAdmins(
                        'Pengajuan kos baru',
                        "Kos #{$kosId} menunggu verifikasi.",
                        '/admin/kos-requests',
                    );

                    return $kosId;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 2) {
                    abort(409, 'Gagal membuat slug kos yang unik. Coba lagi.');
                }
            }
        }

        abort(409, 'Gagal membuat slug kos yang unik. Coba lagi.');
    }

    public function createManagerInvite(int $kosId, User $user): string
    {
        $this->authorizeOwner($kosId, $user);
        $code = strtoupper(bin2hex(random_bytes(5)));

        DB::table('kos_invites')->insert([
            'kos_id' => $kosId,
            'code' => $code,
            'role' => 'manager',
            'created_by' => $user->id,
            'expires_at' => now()->addDays(7),
            'created_at' => now(),
        ]);

        return $code;
    }

    public function acceptInvite(User $user, string $code): int
    {
        return DB::transaction(function () use ($user, $code): int {
            $invite = DB::table('kos_invites')
                ->where('code', strtoupper(trim($code)))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first(['id', 'kos_id', 'role']);
            abort_if($invite === null, 422, 'Kode undangan tidak valid atau sudah kedaluwarsa.');

            try {
                DB::table('kos_members')->insert([
                    'kos_id' => $invite->kos_id,
                    'user_id' => $user->id,
                    'role' => $invite->role,
                    'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                abort(409, 'Kamu sudah terdaftar di kos ini.');
            }

            DB::table('kos_invites')->where('id', $invite->id)->update([
                'used_by' => $user->id,
                'used_at' => now(),
            ]);

            return (int) $invite->kos_id;
        });
    }

    private function authorizeOwner(int $kosId, User $user): void
    {
        $isOwner = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->where('role', 'owner')
            ->exists();
        abort_unless($isOwner, 403, 'Hanya pemilik kos yang dapat membuat undangan.');
    }

    private function nullableText(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
