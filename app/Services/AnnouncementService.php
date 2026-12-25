<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AnnouncementService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $kosId, User $user): array
    {
        $this->authorize($kosId, $user, ['owner', 'manager', 'resident']);
        $announcements = DB::table('announcements as a')
            ->join('users as author', 'author.id', '=', 'a.author_id')
            ->where('a.kos_id', $kosId)
            ->orderByDesc('a.id')
            ->limit(100)
            ->get([
                'a.id',
                'a.title',
                'a.body',
                'a.created_at',
                'author.name as author',
                'author.avatar_file as author_avatar_file',
            ]);
        if ($announcements->isEmpty()) {
            return [];
        }

        $ids = $announcements->pluck('id')->all();
        $historyByAnnouncement = [];
        $history = DB::table('announcement_edits as e')
            ->join('announcements as a', 'a.id', '=', 'e.announcement_id')
            ->join('users as editor', 'editor.id', '=', 'e.editor_id')
            ->where('a.kos_id', $kosId)
            ->whereIn('e.announcement_id', $ids)
            ->orderByDesc('e.id')
            ->get([
                'e.announcement_id',
                'editor.name as editor',
                'e.edited_at',
                'e.previous_title',
                'e.previous_body',
            ]);
        foreach ($history as $edit) {
            $historyByAnnouncement[(int) $edit->announcement_id][] = [
                'editor' => $edit->editor,
                'edited_at' => (string) $edit->edited_at,
                'previous_title' => $edit->previous_title,
                'previous_body' => $edit->previous_body,
            ];
        }

        return $announcements->map(static function (\stdClass $announcement) use ($historyByAnnouncement): array {
            $avatar = (string) ($announcement->author_avatar_file ?? '');

            return [
                'id' => (int) $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'author' => $announcement->author,
                'author_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                    ? '/api/public/avatars/'.$avatar
                    : null,
                'created_at' => (string) $announcement->created_at,
                'edit_history' => $historyByAnnouncement[(int) $announcement->id] ?? [],
            ];
        })->all();
    }

    public function create(
        int $kosId,
        User $user,
        string $title,
        string $body,
        NotificationService $notifications,
    ): int {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $title = trim($title);
        $body = trim($body);
        abort_unless($title !== '' && $body !== '', 422, 'Judul dan isi wajib diisi.');

        return DB::transaction(function () use ($kosId, $user, $title, $body, $notifications): int {
            $announcementId = (int) DB::table('announcements')->insertGetId([
                'kos_id' => $kosId,
                'author_id' => $user->id,
                'title' => $title,
                'body' => $body,
                'created_at' => now(),
            ]);
            $notifications->notifyKosMembers(
                $kosId,
                $user->id,
                'announcement',
                'Pengumuman baru',
                $title,
                '/kos/'.$kosId.'/announcements',
            );

            return $announcementId;
        });
    }

    public function update(int $kosId, int $announcementId, User $user, string $title, string $body): void
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $title = trim($title);
        $body = trim($body);
        abort_unless($title !== '' && $body !== '', 422, 'Judul dan isi wajib diisi.');

        DB::transaction(function () use ($kosId, $announcementId, $user, $title, $body): void {
            $announcement = DB::table('announcements')
                ->where('kos_id', $kosId)
                ->where('id', $announcementId)
                ->lockForUpdate()
                ->first(['title', 'body']);
            abort_if($announcement === null, 404, 'Pengumuman tidak ditemukan.');

            DB::table('announcement_edits')->insert([
                'announcement_id' => $announcementId,
                'editor_id' => $user->id,
                'previous_title' => $announcement->title,
                'previous_body' => $announcement->body,
                'edited_at' => now(),
            ]);
            DB::table('announcements')
                ->where('kos_id', $kosId)
                ->where('id', $announcementId)
                ->update(['title' => $title, 'body' => $body]);
        });
    }

    public function delete(int $kosId, int $announcementId, User $user): void
    {
        $this->authorize($kosId, $user, ['owner', 'manager']);
        $deleted = DB::table('announcements')
            ->where('kos_id', $kosId)
            ->where('id', $announcementId)
            ->delete();
        abort_if($deleted === 0, 404, 'Pengumuman tidak ditemukan.');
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
