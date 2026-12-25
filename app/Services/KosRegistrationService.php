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
        $unread = DB::table('notifications as notification')
            ->selectRaw('COALESCE(SUM(notification.qty), 0)')
            ->whereColumn('notification.user_id', 'km.user_id')
            ->whereColumn('notification.kos_id', 'k.id')
            ->where('notification.is_read', false)
            ->whereIn('notification.type', ['chat', 'announcement']);
        $pendingInvoices = DB::table('invoices as invoice')
            ->whereColumn('invoice.kos_id', 'k.id')
            ->whereIn('invoice.status', ['unpaid', 'pending_verification', 'partial'])
            ->whereRaw(
                'invoice.amount - COALESCE((SELECT SUM(adjustment.amount) FROM invoice_adjustments adjustment WHERE adjustment.invoice_id = invoice.id AND adjustment.status = ? AND adjustment.type IN (?, ?)), 0) - COALESCE((SELECT SUM(payment.amount) FROM payments payment WHERE payment.invoice_id = invoice.id AND payment.status = ?), 0) > 0',
                ['approved', 'reduce', 'waive', 'confirmed'],
            )
            ->where(function ($query): void {
                $query->where('invoice.status', 'partial')
                    ->orWhereRaw('COALESCE(invoice.promised_date, invoice.due_date) < ?', [now()->toDateString()]);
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
            });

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
            ->orderBy('k.name')
            ->select(['k.id', 'k.name', 'k.city', 'k.status', 'km.role'])
            ->selectSub($unread, 'unread_alerts')
            ->selectSub(DB::table('payments as payment')
                ->selectRaw('COUNT(*)')
                ->whereColumn('payment.kos_id', 'k.id')
                ->where('payment.status', 'pending'), 'pending_payments')
            ->selectSub(DB::table('invoice_adjustments as adjustment')
                ->selectRaw('COUNT(*)')
                ->whereColumn('adjustment.kos_id', 'k.id')
                ->where('adjustment.status', 'pending'), 'pending_adjustments')
            ->selectSub(DB::table('tenancy_requests as request')
                ->selectRaw('COUNT(*)')
                ->whereColumn('request.kos_id', 'k.id')
                ->where('request.status', 'pending'), 'pending_requests')
            ->selectSub($pendingInvoices->selectRaw('COUNT(*)'), 'pending_invoices')
            ->get()
            ->map(static function (\stdClass $membership): array {
                $staff = in_array($membership->role, ['owner', 'manager'], true);

                return [
                    'id' => (int) $membership->id,
                    'name' => $membership->name,
                    'city' => $membership->city,
                    'status' => $membership->status,
                    'role' => $membership->role,
                    'alert_count' => (int) $membership->unread_alerts + ($staff
                        ? (int) $membership->pending_payments
                            + (int) $membership->pending_adjustments
                            + (int) $membership->pending_requests
                            + (int) $membership->pending_invoices
                        : 0),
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
                'k.is_listed',
                'k.created_at',
            ])
            ->selectRaw('COALESCE(owner.name, applicant.name, \'\') as contact_name')
            ->selectRaw('COALESCE(owner.email, applicant.email, \'\') as contact_email')
            ->selectRaw(
                "EXISTS(SELECT 1 FROM kos_promotions promotion
                    WHERE promotion.kos_id = k.id
                      AND promotion.status = 'approved'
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
                'is_listed' => (bool) $kos->is_listed,
                'is_featured' => (bool) $kos->is_featured,
                'contact_name' => $kos->contact_name,
                'contact_email' => $kos->contact_email,
                'created_at' => (string) $kos->created_at,
            ])
            ->all();
    }

    public function pendingAdminActionCount(User $admin): int
    {
        abort_unless($admin->is_super_admin, 403, 'Akses khusus admin platform.');

        return DB::table('kos_registration_requests')->where('status', 'pending')->count()
            + DB::table('kos_promotions')->where('status', 'pending')->count();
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
                        'latitude' => $input['latitude'],
                        'longitude' => $input['longitude'],
                        'gender_type' => $input['gender_type'] ?? 'campur',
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
