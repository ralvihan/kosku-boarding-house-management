<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReviewControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_page_and_public_reviews_are_served_by_laravel(): void
    {
        $kosId = $this->createKos();
        $reviewer = User::factory()->create(['name' => 'Raihan Alvian']);
        $this->createReview($kosId, $reviewer, ['author_hidden' => true]);

        $this->get('/k/kos-contoh')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KosDetail')
                ->where('slug', 'kos-contoh')
                ->where('kos.name', 'Kos Contoh'));

        $this->getJson('/api/public/kos/kos-contoh/reviews')
            ->assertOk()
            ->assertJsonPath('data.items.0.author_name', 'R***** A*****')
            ->assertJsonPath('data.items.0.is_mine', false)
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.review_count', 1);
    }

    public function test_active_resident_can_review_once_and_change_own_privacy(): void
    {
        $kosId = $this->createKos();
        $resident = User::factory()->create();
        $this->createActiveTenancy($kosId, $resident);

        $this->actingAs($resident)
            ->postJson("/api/kos/{$kosId}/reviews", [
                'rating' => 5,
                'comment' => 'Pengalaman tinggal yang menyenangkan.',
                'author_hidden' => true,
            ])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id']]);

        $reviewId = (int) DB::table('reviews')->value('id');

        $this->postJson("/api/kos/{$kosId}/reviews", [
            'rating' => 4,
            'comment' => 'Ulasan kedua.',
        ])->assertForbidden();

        $this->patchJson("/api/kos/{$kosId}/reviews/{$reviewId}/name", ['hidden' => false])
            ->assertNoContent();
        $this->patchJson("/api/kos/{$kosId}/reviews/{$reviewId}/avatar", ['hidden' => false])
            ->assertNoContent();

        $this->getJson('/api/public/kos/kos-contoh/reviews')
            ->assertOk()
            ->assertJsonPath('data.items.0.is_mine', true)
            ->assertJsonPath('data.items.0.author_hidden', false)
            ->assertJsonPath('data.items.0.avatar_hidden', false);
    }

    public function test_review_permissions_and_mutations_are_scoped_to_the_same_kos(): void
    {
        $kosId = $this->createKos();
        $otherKosId = $this->createKos(['name' => 'Kos Lain', 'slug' => 'kos-lain']);
        $resident = User::factory()->create();
        $reviewId = $this->createReview($kosId, $resident);
        $formerResident = User::factory()->create();
        $this->createEndedTenancy($kosId, $formerResident);
        $owner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);
        $otherOwner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $otherKosId,
            'user_id' => $otherOwner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);

        $this->actingAs($formerResident)
            ->postJson("/api/kos/{$kosId}/reviews/{$reviewId}/like")
            ->assertNoContent();
        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/reviews/{$reviewId}/reply", ['reply' => 'Terima kasih.'])
            ->assertNoContent();
        $this->actingAs($otherOwner)
            ->deleteJson("/api/kos/{$otherKosId}/reviews/{$reviewId}/reply")
            ->assertNotFound();
        $this->actingAs($resident)
            ->deleteJson("/api/kos/{$otherKosId}/reviews/{$reviewId}")
            ->assertNotFound();

        $this->getJson('/api/public/kos/kos-contoh/reviews')
            ->assertOk()
            ->assertJsonPath('data.items.0.like_count', 1)
            ->assertJsonPath('data.items.0.owner_reply', 'Terima kasih.');
    }

    public function test_review_validation_and_unauthenticated_mutations_are_rejected(): void
    {
        $kosId = $this->createKos();

        $this->postJson("/api/kos/{$kosId}/reviews", ['rating' => 6])
            ->assertUnauthorized();

        $resident = User::factory()->create();
        $this->createActiveTenancy($kosId, $resident);
        $this->actingAs($resident)
            ->postJson("/api/kos/{$kosId}/reviews", ['rating' => 6])
            ->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createKos(array $attributes = []): int
    {
        return (int) DB::table('kos')->insertGetId(array_merge([
            'name' => 'Kos Contoh',
            'slug' => 'kos-contoh',
            'address' => 'Jl. Contoh 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'facilities' => '[]',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function createReview(int $kosId, User $resident, array $attributes = []): int
    {
        $tenancyId = $this->createActiveTenancy($kosId, $resident);

        return (int) DB::table('reviews')->insertGetId(array_merge([
            'kos_id' => $kosId,
            'tenancy_id' => $tenancyId,
            'rating' => 5,
            'comment' => 'Bagus.',
            'is_visible' => true,
            'author_hidden' => false,
            'avatar_hidden' => false,
            'created_at' => now(),
        ], $attributes));
    }

    private function createActiveTenancy(int $kosId, User $resident): int
    {
        $roomTypeId = (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Standar',
            'price_monthly' => 1500000,
            'created_at' => now(),
        ]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'kos_id' => $kosId,
            'room_type_id' => $roomTypeId,
            'number' => 'K'.uniqid(),
            'status' => 'occupied',
            'created_at' => now(),
        ]);

        return (int) DB::table('tenancies')->insertGetId([
            'kos_id' => $kosId,
            'room_id' => $roomId,
            'user_id' => $resident->id,
            'start_date' => now()->toDateString(),
            'monthly_price' => 1500000,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createEndedTenancy(int $kosId, User $resident): void
    {
        $tenancyId = $this->createActiveTenancy($kosId, $resident);
        DB::table('tenancies')->where('id', $tenancyId)->update(['status' => 'ended']);
    }
}
