<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PromotionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_kos_owner_can_view_and_submit_a_promotion(): void
    {
        Storage::fake('local');
        [$kosId, $owner] = $this->createKos();
        $manager = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);
        DB::table('kos_promotion_methods')->where('code', 'bca')->update([
            'account_number' => '1234567890',
            'account_name' => 'KosKu',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get("/kos/{$kosId}/promotion")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KosPromotion')
                ->where('overview.settings.price', 50000)
                ->where('overview.settings.duration_days', 30)
                ->where('overview.methods.0.code', 'bca'));
        $this->actingAs($manager)
            ->get("/kos/{$kosId}/promotion")
            ->assertForbidden();
        $this->post("/api/kos/{$kosId}/promotion", [
            'proof' => UploadedFile::fake()->image('receipt.jpg'),
                'method' => 'bca',
        ])->assertForbidden();
    }

    public function test_promotion_submission_stores_proof_and_notifies_platform_admins(): void
    {
        Storage::fake('local');
        [$kosId, $owner] = $this->createKos();
        $admin = User::factory()->create(['is_super_admin' => true]);
        DB::table('kos_promotion_methods')->where('code', 'bca')->update([
            'account_number' => '1234567890',
            'account_name' => 'KosKu',
            'is_active' => true,
        ]);

        $promotionId = $this->actingAs($owner)
            ->post("/api/kos/{$kosId}/promotion", [
                'proof' => UploadedFile::fake()->image('receipt.jpg'),
                'method' => 'bca',
            ])
            ->assertCreated()
            ->json('data.id');

        $file = DB::table('kos_promotions')->where('id', $promotionId)->value('proof_file');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\.jpg\z/', $file);
        Storage::disk('local')->assertExists('promotion-proofs/'.$file);
        $this->assertDatabaseHas('kos_promotions', [
            'id' => $promotionId,
            'kos_id' => $kosId,
            'owner_id' => $owner->id,
            'amount' => 50000,
            'duration_days' => 30,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'request',
            'title' => 'Bukti pembayaran promosi baru',
            'link' => '/admin/promotions',
        ]);

        $this->post("/api/kos/{$kosId}/promotion", [
            'proof' => UploadedFile::fake()->image('duplicate.jpg'),
                'method' => 'bca',
        ])->assertConflict();
        $this->post("/api/kos/{$kosId}/promotion", [
            'proof' => UploadedFile::fake()->create('receipt.txt', 4, 'text/plain'),
            'method' => 'bca',
        ])->assertUnprocessable();
        $this->assertCount(1, Storage::disk('local')->allFiles('promotion-proofs'));
    }

    public function test_platform_admin_can_review_proof_and_approval_notifies_the_owner(): void
    {
        Storage::fake('local');
        [$kosId, $owner] = $this->createKos();
        $admin = User::factory()->create(['is_super_admin' => true]);
        $file = str_repeat('a', 32).'.png';
        Storage::disk('local')->put('promotion-proofs/'.$file, UploadedFile::fake()->image('proof.png')->getContent());
        $promotionId = (int) DB::table('kos_promotions')->insertGetId([
            'kos_id' => $kosId,
            'owner_id' => $owner->id,
            'amount' => 50000,
            'duration_days' => 30,
            'proof_file' => $file,
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson("/api/admin/promotions/{$promotionId}/proof")
            ->assertForbidden();
        $this->postJson("/api/admin/promotions/{$promotionId}/decide", [
            'approve' => true,
        ])->assertForbidden();
        $this->actingAs($admin)
            ->get("/api/admin/promotions/{$promotionId}/proof")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson("/api/admin/promotions/{$promotionId}/decide", [
            'approve' => true,
            'note' => 'Bukti valid.',
        ])->assertNoContent();

        $promotion = DB::table('kos_promotions')->where('id', $promotionId)->first();
        $this->assertSame('approved', $promotion->status);
        $this->assertSame('2027-01-04 12:00:00', $promotion->expires_at);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'request',
            'title' => 'Promosi Pilihan KosKu aktif',
            'link' => "/kos/{$kosId}/dashboard",
        ]);
    }

    public function test_only_platform_admin_can_change_payment_methods(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['is_super_admin' => true]);
        $data = ['account_number' => '081234567890', 'account_name' => 'KosKu', 'is_active' => true];

        $this->actingAs($owner)->putJson('/api/admin/payment-methods/dana', $data)->assertForbidden();
        $this->actingAs($admin)->putJson('/api/admin/payment-methods/dana', $data)->assertNoContent();
        $this->assertDatabaseHas('kos_promotion_methods', ['code' => 'dana', ...$data]);
    }

    public function test_owner_analytics_include_only_their_kos_promotion_events(): void
    {
        [$firstKosId, $owner] = $this->createKos();
        [$secondKosId, $secondOwner] = $this->createKos();
        $firstPromotion = $this->createPromotion($firstKosId, $owner->id, 'approved');
        $secondPromotion = $this->createPromotion($secondKosId, $secondOwner->id, 'approved');
        DB::table('kos_promotion_events')->insert([
            [
                'promotion_id' => $firstPromotion,
                'event_type' => 'view',
                'occurred_at' => now(),
            ],
            [
                'promotion_id' => $firstPromotion,
                'event_type' => 'view',
                'occurred_at' => now()->subDays(2),
            ],
            [
                'promotion_id' => $firstPromotion,
                'event_type' => 'click',
                'occurred_at' => now(),
            ],
            [
                'promotion_id' => $secondPromotion,
                'event_type' => 'view',
                'occurred_at' => now(),
            ],
        ]);

        $this->actingAs($owner)
            ->getJson("/api/kos/{$firstKosId}/promotion")
            ->assertOk()
            ->assertJsonPath('data.metrics.total', 1)
            ->assertJsonPath('data.metrics.views', 2)
            ->assertJsonPath('data.metrics.clicks', 1)
            ->assertJsonPath('data.metrics.daily.0.date', '2026-11-29')
            ->assertJsonPath('data.metrics.daily.4.views', 1)
            ->assertJsonPath('data.metrics.daily.6.views', 1)
            ->assertJsonPath('data.metrics.daily.6.clicks', 1)
            ->assertJsonPath('data.history.0.views', 2)
            ->assertJsonPath('data.history.0.clicks', 1);
    }

    public function test_public_events_only_count_for_listed_kos_with_active_promotions(): void
    {
        [$activeKosId, $activeOwner] = $this->createKos();
        [$expiredKosId, $expiredOwner] = $this->createKos();
        [$hiddenKosId, $hiddenOwner] = $this->createKos();
        $activePromotion = $this->createPromotion($activeKosId, $activeOwner->id, 'approved');
        $expiredPromotion = $this->createPromotion($expiredKosId, $expiredOwner->id, 'approved');
        $hiddenPromotion = $this->createPromotion($hiddenKosId, $hiddenOwner->id, 'approved');
        DB::table('kos_promotions')->where('id', $expiredPromotion)->update([
            'expires_at' => now()->subDay(),
        ]);
        DB::table('kos')->where('id', $hiddenKosId)->update(['is_listed' => false]);

        foreach ([
            [$activeKosId, 'view'],
            [$activeKosId, 'click'],
            [$expiredKosId, 'view'],
            [$hiddenKosId, 'view'],
        ] as [$kosId, $event]) {
            $slug = DB::table('kos')->where('id', $kosId)->value('slug');
            $this->postJson("/api/public/kos/{$slug}/promotion/{$event}")
                ->assertNoContent();
        }

        $this->assertDatabaseCount('kos_promotion_events', 2);
        $this->assertDatabaseHas('kos_promotion_events', [
            'promotion_id' => $activePromotion,
            'event_type' => 'view',
        ]);
        $this->assertDatabaseHas('kos_promotion_events', [
            'promotion_id' => $activePromotion,
            'event_type' => 'click',
        ]);
        $this->assertDatabaseMissing('kos_promotion_events', [
            'promotion_id' => $expiredPromotion,
        ]);
        $this->assertDatabaseMissing('kos_promotion_events', [
            'promotion_id' => $hiddenPromotion,
        ]);
    }

    /**
     * @return array{int, User}
     */
    private function createKos(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Promosi',
            'slug' => 'kos-promosi-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Promosi 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);

        return [$kosId, $owner];
    }

    private function createPromotion(int $kosId, int $ownerId, string $status): int
    {
        return (int) DB::table('kos_promotions')->insertGetId([
            'kos_id' => $kosId,
            'owner_id' => $ownerId,
            'amount' => 50000,
            'duration_days' => 30,
            'proof_file' => str_repeat((string) $kosId, 32).'.jpg',
            'status' => $status,
            'starts_at' => $status === 'approved' ? now() : null,
            'expires_at' => $status === 'approved' ? now()->addDays(30) : null,
            'created_at' => now(),
        ]);
    }
}
