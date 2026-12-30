<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PromotionService
{
    /**
     * @return array{settings: array<string, mixed>, promotion: array<string, mixed>|null, history: array<int, array<string, mixed>>, metrics: array<string, mixed>}
     */
    public function overview(int $kosId, User $user): array
    {
        $this->authorizeOwner($kosId, $user);
        $history = $this->promotionRows($kosId, 50);

        $used = DB::table('kos_promotions')
            ->where('kos_id', $kosId)
            ->whereIn('status', ['pending', 'approved'])
            ->whereNotNull('package_id')
            ->pluck('package_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return [
            'packages' => array_map(
                static fn (array $package): array => $package + ['bought' => in_array($package['id'], $used, true)],
                (new PromotionPackageService)->all(activeOnly: true),
            ),
            'methods' => array_values(array_filter($this->methods(), static fn (array $method): bool => $method['is_active'])),
            'promotion' => $history[0] ?? null,
            'history' => $history,
            'metrics' => $this->analytics($kosId),
        ];
    }

    /**
     * @return array{promotions: array<int, array<string, mixed>>, metrics: array<string, mixed>, settings: array<string, mixed>}
     */
    public function adminOverview(User $admin): array
    {
        $this->authorizeAdmin($admin);

        return [
            'promotions' => $this->promotionRows(),
            'metrics' => $this->analytics(0),
            'packages' => (new PromotionPackageService)->all(),
            'methods' => $this->methods(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function promotions(User $admin): array
    {
        $this->authorizeAdmin($admin);

        return $this->promotionRows();
    }

    /**
     * @return array<string, mixed>
     */
    public function analyticsForAdmin(User $admin): array
    {
        $this->authorizeAdmin($admin);

        return $this->analytics(0);
    }

    /**
     * @return array<string, mixed>
     */
    public function settingsForAdmin(User $admin): array
    {
        $this->authorizeAdmin($admin);

        return $this->settingsData();
    }

    public function updateMethod(User $admin, string $code, array $data): void
    {
        $this->authorizeAdmin($admin);
        abort_unless(DB::table('kos_promotion_methods')->where('code', $code)->exists(), 404, 'Metode pembayaran tidak ditemukan.');
        DB::table('kos_promotion_methods')->where('code', $code)->update($data);
    }

    public function updateLogo(User $admin, string $code, UploadedFile $logo): void
    {
        $this->authorizeAdmin($admin);
        abort_unless(DB::table('kos_promotion_methods')->where('code', $code)->exists(), 404, 'Metode pembayaran tidak ditemukan.');
        $logo->move(public_path('images/payment'), "{$code}.png");
    }

    private function methods(): array
    {
        return DB::table('kos_promotion_methods')
            ->orderBy('position')
            ->get()
            ->map(static fn (\stdClass $method): array => [
                'code' => $method->code,
                'name' => $method->name,
                'kind' => $method->kind,
                'account_number' => (string) $method->account_number,
                'account_name' => (string) $method->account_name,
                'is_active' => (bool) $method->is_active,
                'logo' => is_file($logo = public_path("images/payment/{$method->code}.png"))
                    ? "/images/payment/{$method->code}.png?v=".filemtime($logo)
                    : null,
            ])
            ->all();
    }

    public function submit(int $kosId, User $user, UploadedFile $proof, string $methodCode, int $packageId, NotificationService $notifications): int
    {
        $this->authorizeOwner($kosId, $user);
        $extension = match (strtolower((string) $proof->getMimeType())) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => throw new RuntimeException('Bukti harus berupa JPG, PNG, WEBP, atau PDF.'),
        };
        $file = bin2hex(random_bytes(16)).'.'.$extension;
        $path = 'promotion-proofs/'.$file;
        $disk = Storage::disk('local');

        if ($proof->storeAs('promotion-proofs', $file, 'local') === false) {
            throw new RuntimeException('Bukti pembayaran gagal disimpan.');
        }

        $persisted = false;

        try {
            $promotionId = DB::transaction(function () use ($kosId, $user, $file, $methodCode, $packageId, $notifications): int {
                $kos = DB::table('kos')
                    ->where('id', $kosId)
                    ->lockForUpdate()
                    ->first(['status', 'is_listed']);
                abort_if($kos === null, 404, 'Kos tidak ditemukan.');
                abort_unless(
                    $kos->status === 'verified' && (bool) $kos->is_listed,
                    409,
                    'Promosi hanya tersedia untuk kos terverifikasi yang tampil di publik.',
                );
                $this->authorizeOwner($kosId, $user);

                $package = DB::table('kos_promotion_packages')
                    ->where('id', $packageId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first(['price', 'duration_days']);
                abort_if($package === null, 409, 'Paket promosi sudah tidak tersedia.');
                abort_if(
                    DB::table('kos_promotions')
                        ->where('kos_id', $kosId)
                        ->where('package_id', $packageId)
                        ->whereIn('status', ['pending', 'approved'])
                        ->exists(),
                    409,
                    'Paket ini sudah pernah dibeli untuk kos ini.',
                );
                $method = DB::table('kos_promotion_methods')
                    ->where('code', $methodCode)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();
                abort_if($method === null, 409, 'Metode pembayaran sedang tidak tersedia. Pilih metode lain.');

                $alreadyPendingOrActive = DB::table('kos_promotions')
                    ->where('kos_id', $kosId)
                    ->where(function ($query): void {
                        $query->where('status', 'pending')
                            ->orWhere(function ($active): void {
                                $active->where('status', 'approved')
                                    ->where(function ($running): void {
                                        $running->where('expires_at', '>', now())->orWhereNotNull('paused_at');
                                    });
                            });
                    })
                    ->exists();
                abort_unless(
                    ! $alreadyPendingOrActive,
                    409,
                    'Kos sudah memiliki pengajuan promosi yang menunggu atau promosi aktif.',
                );

                $promotionId = (int) DB::table('kos_promotions')->insertGetId([
                    'kos_id' => $kosId,
                    'owner_id' => $user->id,
                    'package_id' => $packageId,
                    'amount' => (int) $package->price,
                    'duration_days' => (int) $package->duration_days,
                    'proof_file' => $file,
                    'status' => 'pending',
                    'created_at' => now(),
                ]);
                DB::table('kos_promotion_payments')->insert([
                    'promotion_id' => $promotionId,
                    'name' => $method->name,
                    'account_number' => $method->account_number,
                    'account_name' => $method->account_name,
                ]);
                $notifications->notifySuperAdmins(
                    'Bukti pembayaran promosi baru',
                    'Ada bukti pembayaran Pilihan KosKu yang menunggu verifikasi.',
                    '/admin/promotions',
                );

                return $promotionId;
            });
            $persisted = true;

            return $promotionId;
        } finally {
            if (! $persisted && $disk->exists($path) && ! $disk->delete($path)) {
                report(new RuntimeException('Gagal menghapus bukti promosi yang tidak tersimpan.'));
            }
        }
    }

    public function decide(
        int $promotionId,
        User $admin,
        bool $approve,
        ?string $note,
        NotificationService $notifications,
    ): void {
        $this->authorizeAdmin($admin);
        $note = trim((string) $note);

        DB::transaction(function () use ($promotionId, $admin, $approve, $note, $notifications): void {
            $promotion = DB::table('kos_promotions')
                ->where('id', $promotionId)
                ->lockForUpdate()
                ->first(['kos_id', 'owner_id', 'duration_days', 'status']);
            abort_if($promotion === null, 404, 'Pengajuan promosi tidak ditemukan.');
            abort_unless($promotion->status === 'pending', 409, 'Pengajuan promosi ini sudah diputuskan.');

            if ($approve) {
                $kos = DB::table('kos')
                    ->where('id', $promotion->kos_id)
                    ->lockForUpdate()
                    ->first(['status', 'is_listed']);
                abort_unless(
                    $kos !== null && $kos->status === 'verified' && (bool) $kos->is_listed,
                    409,
                    'Kos harus tetap terverifikasi dan tampil di publik saat promosi disetujui.',
                );
            }

            $now = now();
            $update = [
                'status' => $approve ? 'approved' : 'rejected',
                'admin_note' => $note === '' ? null : $note,
                'decided_by' => $admin->id,
                'decided_at' => $now,
            ];
            if ($approve) {
                $update['starts_at'] = $now;
                $update['expires_at'] = $now->copy()->addDays((int) $promotion->duration_days);
            }
            DB::table('kos_promotions')->where('id', $promotionId)->update($update);

            $notifications->notifyUser(
                (int) $promotion->owner_id,
                (int) $promotion->kos_id,
                'request',
                $approve ? 'Promosi Pilihan KosKu aktif' : 'Pengajuan promosi ditolak',
                $approve
                    ? 'Promosi kos aktif selama '.(int) $promotion->duration_days.' hari.'
                    : 'Pengajuan Pilihan KosKu ditolak.',
                '/kos/'.(int) $promotion->kos_id.'/dashboard',
            );
        });
    }

    public function pause(int $promotionId, User $admin, bool $paused, NotificationService $notifications): void
    {
        $this->authorizeAdmin($admin);

        DB::transaction(function () use ($promotionId, $paused, $notifications): void {
            $promotion = DB::table('kos_promotions')->where('id', $promotionId)->lockForUpdate()->first();
            abort_if($promotion === null, 404, 'Promosi tidak ditemukan.');
            abort_unless($promotion->status === 'approved', 409, 'Hanya promosi yang disetujui yang bisa diubah.');

            if ($paused) {
                abort_unless(
                    $promotion->paused_at === null && Carbon::parse($promotion->expires_at)->isFuture(),
                    409,
                    'Promosi ini tidak sedang berjalan.',
                );
                $update = ['paused_at' => now()];
            } else {
                abort_if($promotion->paused_at === null, 409, 'Promosi ini tidak sedang dinonaktifkan.');
                // Sisa masa tayang dikembalikan penuh.
                $seconds = (int) abs(Carbon::parse($promotion->paused_at)->diffInSeconds(now()));
                $update = ['paused_at' => null, 'expires_at' => Carbon::parse($promotion->expires_at)->addSeconds($seconds)];
            }
            DB::table('kos_promotions')->where('id', $promotionId)->update($update);

            $members = DB::table('kos_members')
                ->where('kos_id', $promotion->kos_id)
                ->whereIn('role', ['owner', 'manager'])
                ->pluck('user_id');
            foreach ($members as $userId) {
                $notifications->notifyUser(
                    (int) $userId,
                    (int) $promotion->kos_id,
                    'request',
                    $paused ? 'Promosi dinonaktifkan admin' : 'Promosi diaktifkan lagi',
                    $paused ? 'Promosi kos dihentikan sementara oleh admin.' : 'Promosi kos kembali tayang.',
                    '/kos/'.(int) $promotion->kos_id.'/dashboard',
                );
            }
        });
    }

    public function proofPath(int $promotionId, User $admin): string
    {
        $this->authorizeAdmin($admin);
        $file = DB::table('kos_promotions')->where('id', $promotionId)->value('proof_file');
        abort_unless(
            is_string($file) && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp|pdf)\z/', $file) === 1,
            404,
            'Bukti promosi tidak ditemukan.',
        );

        $path = 'promotion-proofs/'.$file;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'Bukti promosi belum tersedia di penyimpanan Laravel.');
        $mime = strtolower((string) $disk->mimeType($path));
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 404);

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsData(): array
    {
        $settings = DB::table('kos_promotion_settings')
            ->where('id', 1)
            ->first(['price', 'duration_days']);
        abort_if($settings === null, 500, 'Pengaturan promosi belum tersedia.');

        return [
            'price' => (int) $settings->price,
            'duration_days' => (int) $settings->duration_days,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function promotionRows(?int $kosId = null, ?int $limit = null): array
    {
        $events = DB::table('kos_promotion_events')
            ->select('promotion_id')
            ->selectRaw("SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) as views")
            ->selectRaw("SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) as clicks")
            ->selectRaw("SUM(CASE WHEN event_type = 'view' AND occurred_at >= ? THEN 1 ELSE 0 END) as today_views", [now()->startOfDay()])
            ->selectRaw("SUM(CASE WHEN event_type = 'click' AND occurred_at >= ? THEN 1 ELSE 0 END) as today_clicks", [now()->startOfDay()])
            ->groupBy('promotion_id');

        $query = DB::table('kos_promotions as promotion')
            ->join('kos', 'kos.id', '=', 'promotion.kos_id')
            ->join('users as owner', 'owner.id', '=', 'promotion.owner_id')
            ->leftJoinSub($events, 'event_stats', 'event_stats.promotion_id', '=', 'promotion.id')
            ->when($kosId !== null, static fn ($builder) => $builder->where('promotion.kos_id', $kosId))
            ->orderByDesc('promotion.created_at')
            ->orderByDesc('promotion.id');
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->leftJoin('kos_promotion_packages as package', 'package.id', '=', 'promotion.package_id')
            ->leftJoin('kos_promotion_payments as payment', 'payment.promotion_id', '=', 'promotion.id')->get([
            'payment.name as method_name',
            'payment.account_number as method_number',
            'promotion.id',
            'promotion.kos_id',
            'kos.name as kos_name',
            'owner.name as owner_name',
            'owner.avatar_file as owner_avatar_file',
            'owner.email as owner_email',
            'promotion.amount',
            'promotion.duration_days',
            'promotion.status',
            'promotion.admin_note as note',
            'promotion.proof_file',
            'promotion.created_at',
            'promotion.decided_at',
            'promotion.expires_at',
            'promotion.starts_at',
            'promotion.paused_at',
            'package.title as package_title',
            'event_stats.views',
            'event_stats.clicks',
            'event_stats.today_views',
            'event_stats.today_clicks',
        ])->map(static function (\stdClass $promotion): array {
            $active = $promotion->status === 'approved'
                && $promotion->paused_at === null
                && $promotion->expires_at !== null
                && Carbon::parse((string) $promotion->expires_at)->isFuture();

            return [
                'id' => (int) $promotion->id,
                'method' => $promotion->method_name === null ? null : $promotion->method_name.' · '.$promotion->method_number,
                'kos_id' => (int) $promotion->kos_id,
                'kos_name' => $promotion->kos_name,
                'owner_name' => $promotion->owner_name,
                'owner_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) ($promotion->owner_avatar_file)) === 1 ? '/api/public/avatars/'.$promotion->owner_avatar_file : null,
                'owner_email' => $promotion->owner_email,
                'amount' => (int) $promotion->amount,
                'duration_days' => (int) $promotion->duration_days,
                'status' => $promotion->status,
                'note' => $promotion->note,
                'has_proof' => is_string($promotion->proof_file) && $promotion->proof_file !== '',
                'created_at' => (string) $promotion->created_at,
                'decided_at' => $promotion->decided_at === null ? null : (string) $promotion->decided_at,
                'expires_at' => $promotion->expires_at === null ? null : (string) $promotion->expires_at,
                'is_active' => $active,
                'is_paused' => $promotion->status === 'approved' && $promotion->paused_at !== null,
                'package_title' => $promotion->package_title,
                'starts_at' => $promotion->starts_at === null ? null : (string) $promotion->starts_at,
                'views' => (int) ($promotion->views ?? 0),
                'clicks' => (int) ($promotion->clicks ?? 0),
                'today_views' => (int) ($promotion->today_views ?? 0),
                'today_clicks' => (int) ($promotion->today_clicks ?? 0),
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function analytics(int $kosId): array
    {
        $promotions = DB::table('kos_promotions')
            ->when($kosId > 0, static fn ($query) => $query->where('kos_id', $kosId));
        $totals = (clone $promotions)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(DISTINCT kos_id) as kos_count')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved")
            ->selectRaw("SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected")
            ->selectRaw("SUM(CASE WHEN status = 'approved' AND expires_at > ? AND paused_at IS NULL THEN 1 ELSE 0 END) as active", [now()])
            ->first();

        $events = DB::table('kos_promotion_events as promotion_event')
            ->join('kos_promotions as promotion', 'promotion.id', '=', 'promotion_event.promotion_id')
            ->when($kosId > 0, static fn ($query) => $query->where('promotion.kos_id', $kosId));
        $eventTotals = (clone $events)
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'view' THEN 1 ELSE 0 END) as views")
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'click' THEN 1 ELSE 0 END) as clicks")
            ->first();

        $dailyStart = now()->startOfDay()->subDays(6);
        $daily = [];
        for ($index = 0; $index < 7; $index++) {
            $date = $dailyStart->copy()->addDays($index)->toDateString();
            $daily[$date] = ['date' => $date, 'submissions' => 0, 'views' => 0, 'clicks' => 0];
        }
        $dailySubmissions = (clone $promotions)
            ->where('created_at', '>=', $dailyStart)
            ->selectRaw('DATE(created_at) as period, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->get();
        foreach ($dailySubmissions as $row) {
            if (isset($daily[$row->period])) {
                $daily[$row->period]['submissions'] = (int) $row->total;
            }
        }
        $dailyEvents = (clone $events)
            ->where('promotion_event.occurred_at', '>=', $dailyStart)
            ->selectRaw('DATE(promotion_event.occurred_at) as period')
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'view' THEN 1 ELSE 0 END) as views")
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'click' THEN 1 ELSE 0 END) as clicks")
            ->groupByRaw('DATE(promotion_event.occurred_at)')
            ->get();
        foreach ($dailyEvents as $row) {
            if (isset($daily[$row->period])) {
                $daily[$row->period]['views'] = (int) $row->views;
                $daily[$row->period]['clicks'] = (int) $row->clicks;
            }
        }

        $monthStart = now()->startOfMonth()->subMonths(11);
        $monthly = [];
        for ($index = 0; $index < 12; $index++) {
            $date = $monthStart->copy()->addMonths($index)->toDateString();
            $monthly[substr($date, 0, 7)] = [
                'date' => $date,
                'submissions' => 0,
                'views' => 0,
                'clicks' => 0,
            ];
        }
        $monthlySubmissions = (clone $promotions)
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('SUBSTR(created_at, 1, 7) as period, COUNT(*) as total')
            ->groupByRaw('SUBSTR(created_at, 1, 7)')
            ->get();
        foreach ($monthlySubmissions as $row) {
            if (isset($monthly[$row->period])) {
                $monthly[$row->period]['submissions'] = (int) $row->total;
            }
        }
        $monthlyEvents = (clone $events)
            ->where('promotion_event.occurred_at', '>=', $monthStart)
            ->selectRaw('SUBSTR(promotion_event.occurred_at, 1, 7) as period')
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'view' THEN 1 ELSE 0 END) as views")
            ->selectRaw("SUM(CASE WHEN promotion_event.event_type = 'click' THEN 1 ELSE 0 END) as clicks")
            ->groupByRaw('SUBSTR(promotion_event.occurred_at, 1, 7)')
            ->get();
        foreach ($monthlyEvents as $row) {
            if (isset($monthly[$row->period])) {
                $monthly[$row->period]['views'] = (int) $row->views;
                $monthly[$row->period]['clicks'] = (int) $row->clicks;
            }
        }

        return [
            'kos_count' => (int) ($totals->kos_count ?? 0),
            'total' => (int) ($totals->total ?? 0),
            'pending' => (int) ($totals->pending ?? 0),
            'approved' => (int) ($totals->approved ?? 0),
            'rejected' => (int) ($totals->rejected ?? 0),
            'active' => (int) ($totals->active ?? 0),
            'views' => (int) ($eventTotals->views ?? 0),
            'clicks' => (int) ($eventTotals->clicks ?? 0),
            'daily' => array_values($daily),
            'monthly' => array_values($monthly),
        ];
    }

    private function authorizeOwner(int $kosId, User $user): void
    {
        $owner = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->where('role', 'owner')
            ->exists();
        abort_unless($owner, 403, 'Hanya pemilik kos yang dapat mengelola promosi.');
    }

    private function authorizeAdmin(User $user): void
    {
        abort_unless($user->is_super_admin, 403, 'Akses khusus admin platform.');
    }
}
