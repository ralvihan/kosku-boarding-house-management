<?php

namespace App\Http\Middleware;

use App\Services\KosBadgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $userData = $user?->toArray();

        if ($userData !== null) {
            $avatarFile = $user->avatar_file;
            unset($userData['avatar_file']);
            $userData['avatar_url'] = is_string($avatarFile)
                && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatarFile) === 1
                    ? '/api/public/avatars/'.$avatarFile
                    : null;

            $coverFile = $user->cover_file;
            unset($userData['cover_file']);
            $userData['cover_url'] = is_string($coverFile)
                && preg_match('/\\A[a-f0-9]{32}\\.(?:jpg|png|webp)\\z/', $coverFile) === 1
                    ? '/api/public/avatars/'.$coverFile
                    : null;
        }

        return [
            ...parent::share($request),
            // Tanggal acara pribadi untuk titik biru di semua kalender.
            'acaraSaya' => fn (): array => $request->user()
                ? \Illuminate\Support\Facades\DB::table('calendar_events')->where('user_id', $request->user()->id)->pluck('date')->all()
                : [],
            'name' => config('app.name'),
            'auth' => [
                'user' => $userData,
            ],
            'isPlatformAdmin' => (bool) $user?->is_super_admin,
            // Harus di atas notificationUnread: halaman yang dibuka ditandai dibaca dulu.
            'kosUnread' => fn (): object => (object) $this->kosUnread($request),
            // Juga di atas notificationUnread.
            'navUnread' => fn (): object => (object) $this->navUnread($request),
            'notificationUnread' => fn (): int => $request->user() === null
                ? 0
                : (int) DB::table('notifications')
                    ->where('user_id', $request->user()->id)
                    ->where('is_read', false)
                    ->sum('qty'),
            'currentKos' => function () use ($request): ?array {
                $kosId = $request->route()?->parameter('kosId');
                if ($request->user() === null || $kosId === null || $request->is('admin/*')) {
                    return null;
                }
                $kos = DB::table('kos_members as m')->join('kos as k', 'k.id', '=', 'm.kos_id')
                    ->where('m.user_id', $request->user()->id)->where('k.id', (int) $kosId)
                    ->first(['k.id', 'k.slug', 'k.name', 'k.status', 'k.status_note', 'm.role']);

                return $kos === null ? null : ['id' => (int) $kos->id, 'slug' => $kos->slug, 'name' => $kos->name, 'role' => $kos->role, 'status' => $kos->status, 'status_note' => $kos->status_note];
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Angka untuk menu di luar halaman kos.
     *
     * @return array<string, int>
     */
    private function navUnread(Request $request): array
    {
        if ($request->user() === null) {
            return [];
        }

        $menus = [
            'riwayat' => ['riwayat-persetujuan', ['/appeals/%']],
            'pengajuan' => ['admin/kos-requests', ['/admin/appeals/%', '/admin/kos-requests%']],
            'promosi' => ['admin/promotions', ['/admin/promotions%']],
        ];
        $opened = $request->isMethod('GET') && $request->header('Purpose') !== 'prefetch';
        $counts = [];

        foreach ($menus as $key => [$path, $links]) {
            $unread = DB::table('notifications')
                ->where('user_id', $request->user()->id)
                ->where('is_read', false)
                ->where(function ($query) use ($links): void {
                    foreach ($links as $link) {
                        $query->orWhere('link', 'like', $link);
                    }
                });
            if ($opened && $request->is($path)) {
                (clone $unread)->update(['is_read' => true]);
            }
            $counts[$key] = (int) $unread->sum('qty');
        }

        return $counts;
    }

    /**
     * Notifikasi belum dibaca di kos yang sedang dibuka, dikelompokkan per menu.
     *
     * @return array<string, int>
     */
    private function kosUnread(Request $request): array
    {
        $kosId = (int) $request->route()?->parameter('kosId');
        if ($request->user() === null || $kosId === 0 || $request->is('admin/*')) {
            return [];
        }

        $userId = $request->user()->id;
        $menu = $request->segment(3);
        if ($request->isMethod('GET') && $request->header('Purpose') !== 'prefetch' && $menu !== null) {
            $link = "/kos/{$kosId}/{$menu}";
            DB::table('notifications')
                ->where('user_id', $userId)
                ->where('kos_id', $kosId)
                ->where('is_read', false)
                ->where(fn ($query) => $query->where('link', $link)->orWhere('link', 'like', $link.'/%'))
                ->update(['is_read' => true]);
        }

        $role = (string) DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $userId)->value('role');

        return app(KosBadgeService::class)->counts($kosId, $userId, $role);
    }
}
