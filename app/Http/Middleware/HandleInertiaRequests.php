<?php

namespace App\Http\Middleware;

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
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $userData,
            ],
            'isPlatformAdmin' => (bool) $user?->is_super_admin,
            'notificationUnread' => fn (): int => $request->user() === null
                ? 0
                : (int) DB::table('notifications')
                    ->where('user_id', $request->user()->id)
                    ->where('is_read', false)
                    ->sum('qty'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
