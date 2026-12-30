<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    private const TYPES = ['chat', 'announcement', 'payment', 'request', 'adjustment'];

    /**
     * @return array{items: array<int, array<string, mixed>>, unread: int, unread_by_kos: object, has_more: bool}
     */
    public function list(User $user, int $limit = 30, ?string $beforeCreatedAt = null, ?int $beforeId = null): array
    {
        $limit = max(1, min(100, $limit));
        $query = DB::table('notifications')
            ->where('user_id', $user->id);
        if ($beforeCreatedAt !== null && $beforeId !== null) {
            $query->where(function ($cursor) use ($beforeCreatedAt, $beforeId): void {
                $cursor->where('created_at', '<', $beforeCreatedAt)
                    ->orWhere(function ($sameTime) use ($beforeCreatedAt, $beforeId): void {
                        $sameTime->where('created_at', $beforeCreatedAt)
                            ->where('id', '<', $beforeId);
                    });
            });
        }

        $rows = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get([
                'id',
                'kos_id',
                'actor_id',
                'type',
                'title',
                'body',
                'link',
                'qty',
                'is_read',
                'created_at',
            ]);
        $hasMore = $rows->count() > $limit;
        if ($hasMore) {
            $rows = $rows->take($limit);
        }

        // Notif obrolan tanpa pengirim (misal dari seeder): pakai pengirim pesan terakhir di kos itu.
        foreach ($rows as $row) {
            if ($row->type === 'chat' && $row->actor_id === null && $row->kos_id !== null) {
                $row->actor_id = DB::table('chat_messages')
                    ->where('kos_id', $row->kos_id)
                    ->where('sender_id', '!=', $user->id)
                    ->orderByDesc('id')
                    ->value('sender_id');
            }
        }

        $actors = DB::table('users')
            ->whereIn('id', $rows->pluck('actor_id')->filter()->unique()->all())
            ->get(['id', 'name', 'avatar_file'])
            ->keyBy('id');

        $unreadByKos = DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->whereNotNull('kos_id')
            ->select('kos_id')
            ->selectRaw('COALESCE(SUM(qty), 0) as unread')
            ->groupBy('kos_id')
            ->pluck('unread', 'kos_id')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        return [
            'items' => $rows->map(static fn (\stdClass $row): array => [
                'actor' => self::actor($actors->get($row->actor_id)),
                'id' => (int) $row->id,
                'kos_id' => $row->kos_id === null ? null : (int) $row->kos_id,
                'type' => $row->type,
                'title' => $row->title,
                'body' => $row->body,
                'link' => self::safeLink((string) $row->link),
                'qty' => (int) $row->qty,
                'is_read' => (bool) $row->is_read,
                'created_at' => (string) $row->created_at,
            ])->all(),
            'unread' => $this->unreadCount($user),
            'unread_by_kos' => (object) $unreadByKos,
            'has_more' => $hasMore,
        ];
    }

    /** null = notifikasi sistem */
    private static function actor(?\stdClass $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $file = (string) ($user->avatar_file ?? '');

        return [
            'name' => $user->name,
            'avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $file) === 1
                ? '/api/public/avatars/'.$file
                : null,
        ];
    }

    public function unreadCount(User $user): int
    {
        return (int) DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->sum('qty');
    }

    public function markRead(User $user, int $notificationId): void
    {
        $query = DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('id', $notificationId);
        abort_unless($query->exists(), 404, 'Notifikasi tidak ditemukan.');

        $query->update(['is_read' => true]);
    }

    public function markAllRead(User $user): void
    {
        DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }

    /**
     * @param  array<int, string>  $types
     */
    public function markKosRead(int $kosId, User $user, array $types): void
    {
        $member = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->exists();
        abort_unless($member, 403, 'Kamu bukan anggota kos ini.');
        abort_unless($types !== [], 422, 'Pilih minimal satu jenis notifikasi.');
        abort_unless(array_diff($types, self::TYPES) === [], 422, 'Jenis notifikasi tidak valid.');

        DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('kos_id', $kosId)
            ->where('is_read', false)
            ->whereIn('type', array_values(array_unique($types)))
            ->update(['is_read' => true]);
    }

    public function notifyKosMembers(
        int $kosId,
        int $exceptUserId,
        string $type,
        string $titlePrefix,
        string $body,
        string $link,
    ): void {
        $this->notifyKosAudience($kosId, $exceptUserId, $type, $titlePrefix, $body, $link, false);
    }

    public function notifyKosStaff(
        int $kosId,
        int $exceptUserId,
        string $type,
        string $titlePrefix,
        string $body,
        string $link,
    ): void {
        $this->notifyKosAudience($kosId, $exceptUserId, $type, $titlePrefix, $body, $link, true);
    }

    public function notifySuperAdmins(string $title, string $body, string $link): void
    {
        $this->assertType('request');
        DB::transaction(function () use ($title, $body, $link): void {
            $admins = DB::table('users')->where('is_super_admin', true)->pluck('id');
            foreach ($admins as $userId) {
                $this->insert((int) $userId, null, 'request', $title, $body, $link);
            }
        });
    }

    public function notifyUser(
        int $userId,
        ?int $kosId,
        string $type,
        string $title,
        string $body,
        string $link,
    ): void {
        $this->assertType($type);
        DB::transaction(function () use ($userId, $kosId, $type, $title, $body, $link): void {
            $this->insert($userId, $kosId, $type, $title, $body, $link);
        });
    }

    private function notifyKosAudience(
        int $kosId,
        int $exceptUserId,
        string $type,
        string $titlePrefix,
        string $body,
        string $link,
        bool $staffOnly,
    ): void {
        $this->assertType($type);
        DB::transaction(function () use ($kosId, $exceptUserId, $type, $titlePrefix, $body, $link, $staffOnly): void {
            $kosName = DB::table('kos')->where('id', $kosId)->value('name');
            abort_if($kosName === null, 404, 'Kos tidak ditemukan.');
            $members = DB::table('kos_members as member')
                ->where('member.kos_id', $kosId)
                ->where('member.user_id', '!=', $exceptUserId)
                ->when(
                    $staffOnly,
                    static fn ($query) => $query->whereIn('member.role', ['owner', 'manager']),
                    static fn ($query) => $query->where(function ($audience) {
                        $audience->whereIn('member.role', ['owner', 'manager'])
                            ->orWhereExists(function ($tenancy): void {
                                $tenancy->selectRaw('1')
                                    ->from('tenancies')
                                    ->whereColumn('tenancies.kos_id', 'member.kos_id')
                                    ->whereColumn('tenancies.user_id', 'member.user_id')
                                    ->where('tenancies.status', 'active');
                            });
                    }),
                )
                ->pluck('member.user_id');
            $title = $this->truncate($titlePrefix.' · '.$kosName, 190);
            $body = $this->truncate($body, 200);
            foreach ($members as $userId) {
                $this->insert((int) $userId, $kosId, $type, $title, $body, $link);
            }
        });
    }

    private function insert(
        int $userId,
        ?int $kosId,
        string $type,
        string $title,
        string $body,
        string $link,
    ): void {
        // Sistem: tanpa login (cron), aksi super admin, diri sendiri, atau tagihan massal.
        $actor = Auth::user();
        $isSystem = $actor === null || $actor->is_super_admin
            || $actor->id === $userId || $title === 'Tagihan baru';

        DB::table('notifications')->insert([
            'actor_id' => $isSystem ? null : $actor->id,
            'user_id' => $userId,
            'kos_id' => $kosId,
            'type' => $type,
            'title' => $this->truncate($title, 190),
            'body' => $this->truncate($body, 255),
            'link' => $this->safeLink($link),
            'created_at' => now(),
        ]);
    }

    private function assertType(string $type): void
    {
        abort_unless(in_array($type, self::TYPES, true), 422, 'Jenis notifikasi tidak valid.');
    }

    private function truncate(string $value, int $maxLength): string
    {
        $value = trim($value);
        if (mb_strlen($value) <= $maxLength) {
            return $value;
        }

        return mb_substr($value, 0, $maxLength - 1).'…';
    }

    private static function safeLink(string $link): string
    {
        $link = trim($link);

        return str_starts_with($link, '/')
            && ! str_starts_with($link, '//')
            && ! str_contains($link, '\\')
            ? $link
            : '';
    }
}
