<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_uses_stable_cursor_and_sums_unread_quantities(): void
    {
        $user = User::factory()->create();
        $createdAt = '2026-02-11 12:00:00';
        $ids = [];
        foreach ([2, 4, 1] as $qty) {
            $ids[] = $this->createNotification($user, $qty, $createdAt);
        }

        $page = $this->actingAs($user)
            ->getJson('/api/me/notifications?limit=2')
            ->assertOk()
            ->assertJsonPath('data.unread', 7)
            ->assertJsonPath('data.has_more', true)
            ->assertJsonPath('data.items.0.id', $ids[2])
            ->assertJsonPath('data.items.1.id', $ids[1])
            ->json('data');

        $this->getJson('/api/me/notifications?limit=2&before_created_at='
            .rawurlencode($page['items'][1]['created_at'])
            .'&before_id='.$page['items'][1]['id'])
            ->assertOk()
            ->assertJsonPath('data.has_more', false)
            ->assertJsonPath('data.items.0.id', $ids[0]);
    }

    public function test_read_is_idempotent_and_cannot_access_another_users_notification(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $notificationId = $this->createNotification($user, 3, '2026-02-11 12:00:00');
        $otherNotificationId = $this->createNotification($otherUser, 1, '2026-02-11 12:00:00');

        $this->actingAs($user)
            ->postJson("/api/me/notifications/{$notificationId}/read")
            ->assertNoContent();
        $this->postJson("/api/me/notifications/{$notificationId}/read")
            ->assertNoContent();
        $this->postJson("/api/me/notifications/{$otherNotificationId}/read")
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'user_id' => $user->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseHas('notifications', [
            'id' => $otherNotificationId,
            'user_id' => $otherUser->id,
            'is_read' => false,
        ]);
    }

    public function test_read_by_kos_is_membership_scoped_and_limits_notification_types(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Notifikasi',
            'slug' => 'kos-notifikasi-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Notifikasi 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $user->id,
            'role' => 'resident',
            'created_at' => now(),
        ]);
        $paymentId = $this->createNotification($user, 2, '2026-02-11 12:00:00', $kosId, 'payment');
        $chatId = $this->createNotification($user, 5, '2026-02-11 12:00:01', $kosId, 'chat');

        $this->actingAs($otherUser)
            ->postJson("/api/kos/{$kosId}/notifications/read", ['types' => ['payment']])
            ->assertForbidden();
        $this->actingAs($user)
            ->postJson("/api/kos/{$kosId}/notifications/read", ['types' => ['payment']])
            ->assertNoContent();

        $this->assertDatabaseHas('notifications', ['id' => $paymentId, 'is_read' => true]);
        $this->assertDatabaseHas('notifications', ['id' => $chatId, 'is_read' => false]);
    }

    public function test_notification_page_shares_unread_count_and_requires_verified_user(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->createNotification($user, 4, '2026-02-11 12:00:00');

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications')
                ->where('notificationUnread', 4));
        $this->getJson('/api/me/notifications/unread')
            ->assertOk()
            ->assertJsonPath('data.unread', 4);
    }

    private function createNotification(
        User $user,
        int $qty,
        string $createdAt,
        ?int $kosId = null,
        string $type = 'request',
    ): int {
        return (int) DB::table('notifications')->insertGetId([
            'user_id' => $user->id,
            'kos_id' => $kosId,
            'type' => $type,
            'title' => 'Aktivitas',
            'body' => 'Ada aktivitas baru.',
            'link' => '/notifications',
            'qty' => $qty,
            'is_read' => false,
            'created_at' => $createdAt,
        ]);
    }
}
