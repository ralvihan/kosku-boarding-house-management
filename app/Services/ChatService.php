<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChatService
{
    public function assertCanChat(int $kosId, User $user): void
    {
        $role = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->value('role');
        abort_if($role === null, 403, 'Kamu bukan anggota kos ini.');
        if ($role === 'resident') {
            $activeTenancy = DB::table('tenancies')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();
            abort_unless($activeTenancy, 403, 'Obrolan hanya untuk penghuni aktif kos ini.');

            return;
        }

        abort_unless(in_array($role, ['owner', 'manager'], true), 403, 'Akses obrolan ditolak.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(
        int $kosId,
        User $user,
        int $limit = 50,
        ?int $beforeId = null,
        ?int $afterId = null,
    ): array {
        $this->assertCanChat($kosId, $user);
        abort_unless($beforeId === null || $afterId === null, 422, 'Gunakan satu cursor obrolan.');
        $limit = max(1, min(100, $limit));

        $query = DB::table('chat_messages as message')
            ->join('users as sender', 'sender.id', '=', 'message.sender_id')
            ->leftJoin('kos_members as member', function ($join): void {
                $join->on('member.kos_id', '=', 'message.kos_id')
                    ->on('member.user_id', '=', 'message.sender_id');
            })
            ->where('message.kos_id', $kosId);
        if ($afterId !== null) {
            $query->where('message.id', '>', $afterId)
                ->orderBy('message.id')
                ->limit($limit);
        } elseif ($beforeId !== null) {
            $query->where('message.id', '<', $beforeId)
                ->orderByDesc('message.id')
                ->limit($limit);
        } else {
            $query->orderByDesc('message.id')->limit($limit);
        }

        $messages = $query->get([
            'message.id',
            'message.kos_id',
            'message.sender_id',
            'sender.name as sender_name',
            'sender.avatar_file',
            'member.role as sender_role',
            'message.body',
            'message.created_at',
        ]);
        if ($afterId === null) {
            $messages = $messages->reverse()->values();
        }

        return $messages->map(static function (\stdClass $message): array {
            $avatar = (string) ($message->avatar_file ?? '');

            return [
                'id' => (int) $message->id,
                'kos_id' => (int) $message->kos_id,
                'sender_id' => (int) $message->sender_id,
                'sender_name' => $message->sender_name,
                'sender_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                    ? '/api/public/avatars/'.$avatar
                    : null,
                'sender_role' => (string) ($message->sender_role ?? ''),
                'body' => $message->body,
                'created_at' => (string) $message->created_at,
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function post(int $kosId, User $user, string $body): array
    {
        $body = trim($body);
        abort_unless($body !== '', 422, 'Pesan tidak boleh kosong.');
        abort_unless(mb_strlen($body) <= 2000, 422, 'Pesan terlalu panjang (maksimal 2000 karakter).');

        return DB::transaction(function () use ($kosId, $user, $body): array {
            $this->assertCanChat($kosId, $user);
            $messageId = (int) DB::table('chat_messages')->insertGetId([
                'kos_id' => $kosId,
                'sender_id' => $user->id,
                'body' => $body,
                'created_at' => now(),
            ]);
            $message = DB::table('chat_messages as message')
                ->join('users as sender', 'sender.id', '=', 'message.sender_id')
                ->leftJoin('kos_members as member', function ($join): void {
                    $join->on('member.kos_id', '=', 'message.kos_id')
                        ->on('member.user_id', '=', 'message.sender_id');
                })
                ->where('message.kos_id', $kosId)
                ->where('message.id', $messageId)
                ->first([
                    'message.id',
                    'message.kos_id',
                    'message.sender_id',
                    'sender.name as sender_name',
                    'sender.avatar_file',
                    'member.role as sender_role',
                    'message.body',
                    'message.created_at',
                ]);
            abort_if($message === null, 500, 'Pesan gagal dimuat setelah dikirim.');
            $result = $this->formatMessage($message);
            $this->notifyChatAudience($kosId, $user->id, $message->sender_name, $body);

            return $result;
        });
    }

    public function markRead(int $kosId, User $user): void
    {
        $this->assertCanChat($kosId, $user);
        DB::table('notifications')
            ->where('user_id', $user->id)
            ->where('kos_id', $kosId)
            ->where('type', 'chat')
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }

    private function notifyChatAudience(int $kosId, int $senderId, string $senderName, string $body): void
    {
        $kosName = DB::table('kos')->where('id', $kosId)->value('name');
        abort_if($kosName === null, 404, 'Kos tidak ditemukan.');
        $recipients = DB::table('kos_members as member')
            ->where('member.kos_id', $kosId)
            ->where('member.user_id', '!=', $senderId)
            ->where(function ($audience): void {
                $audience->whereIn('member.role', ['owner', 'manager'])
                    ->orWhereExists(function ($tenancy): void {
                        $tenancy->selectRaw('1')
                            ->from('tenancies')
                            ->whereColumn('tenancies.kos_id', 'member.kos_id')
                            ->whereColumn('tenancies.user_id', 'member.user_id')
                            ->where('tenancies.status', 'active');
                    });
            })
            ->pluck('member.user_id');
        $title = $this->truncate('Obrolan · '.$kosName, 190);
        $preview = $this->truncate($senderName.': '.$body, 200);
        $link = '/kos/'.$kosId.'/chat';

        foreach ($recipients as $recipientId) {
            $query = DB::table('notifications')
                ->where('user_id', $recipientId)
                ->where('kos_id', $kosId)
                ->where('type', 'chat')
                ->where('is_read', false)
                ->orderByDesc('id');
            $existing = $query->lockForUpdate()->first(['id']);
            if ($existing === null) {
                DB::table('notifications')->insert([
                    'user_id' => $recipientId,
                    'kos_id' => $kosId,
                    'type' => 'chat',
                    'actor_id' => $senderId,
                    'title' => $title,
                    'body' => $preview,
                    'link' => $link,
                    'qty' => 1,
                    'is_read' => false,
                    'created_at' => now(),
                ]);

                continue;
            }

            DB::table('notifications')
                ->where('id', $existing->id)
                ->update([
                    'title' => $title,
                    'body' => $preview,
                    'link' => $link,
                    'actor_id' => $senderId,
                    'qty' => DB::raw('qty + 1'),
                    'created_at' => now(),
                ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(\stdClass $message): array
    {
        $avatar = (string) ($message->avatar_file ?? '');

        return [
            'id' => (int) $message->id,
            'kos_id' => (int) $message->kos_id,
            'sender_id' => (int) $message->sender_id,
            'sender_name' => $message->sender_name,
            'sender_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $avatar) === 1
                ? '/api/public/avatars/'.$avatar
                : null,
            'sender_role' => (string) ($message->sender_role ?? ''),
            'body' => $message->body,
            'created_at' => (string) $message->created_at,
        ];
    }

    private function truncate(string $value, int $maxLength): string
    {
        $value = trim($value);
        if (mb_strlen($value) <= $maxLength) {
            return $value;
        }

        return mb_substr($value, 0, $maxLength - 1).'…';
    }
}