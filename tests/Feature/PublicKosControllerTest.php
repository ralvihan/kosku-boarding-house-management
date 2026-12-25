<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicKosControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_listings_include_aggregates_and_exclude_unlisted_kos(): void
    {
        $kosId = $this->createKos();
        $roomTypeId = $this->createRoomType($kosId);
        $this->createRoom($kosId, $roomTypeId, 'A1', 'available');
        $occupiedRoomId = $this->createRoom($kosId, $roomTypeId, 'A2', 'occupied');
        $tenancyId = $this->createActiveTenancy($kosId, $occupiedRoomId);

        DB::table('reviews')->insert([
            'kos_id' => $kosId,
            'tenancy_id' => $tenancyId,
            'rating' => 5,
            'comment' => 'Bagus',
            'is_visible' => true,
            'created_at' => now(),
        ]);
        DB::table('kos_photos')->insert([
            'kos_id' => $kosId,
            'file_name' => str_repeat('a', 32).'.webp',
            'sort_order' => 1,
        ]);
        $this->createKos(['name' => 'Draft Kos', 'slug' => 'draft-kos', 'status' => 'draft']);

        $this->getJson('/api/public/kos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kos Contoh')
            ->assertJsonPath('data.0.min_price', 1500000)
            ->assertJsonPath('data.0.room_count', 2)
            ->assertJsonPath('data.0.available_rooms', 1)
            ->assertJsonPath('data.0.occupied_rooms', 1)
            ->assertJsonPath('data.0.rating', 5)
            ->assertJsonPath('data.0.review_count', 1)
            ->assertJsonPath('data.0.min_size', 14)
            ->assertJsonPath('data.0.photos.0', '/api/public/kos-photos/'.str_repeat('a', 32).'.webp');
    }

    public function test_public_listing_can_be_filtered_and_sorted_by_campus_distance(): void
    {
        $campusId = DB::table('campuses')->insertGetId([
            'name' => 'Kampus Utama',
            'city' => 'Bandung',
            'latitude' => -6.9,
            'longitude' => 107.6,
        ]);
        $this->createKos(['name' => 'Kos Jauh', 'slug' => 'kos-jauh', 'latitude' => -6.9, 'longitude' => 107.7]);
        $this->createKos(['name' => 'Kos Dekat', 'slug' => 'kos-dekat', 'latitude' => -6.9, 'longitude' => 107.601]);

        $this->getJson('/api/public/campuses')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kampus Utama');

        $filtered = $this->getJson('/api/public/kos?campus_id='.$campusId.'&q=Dekat');
        $filtered
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kos Dekat');
        $this->assertGreaterThan(0, $filtered->json('data.0.campus_distance_km'));

        $this->getJson('/api/public/kos?campus_id='.$campusId)
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kos Dekat');

        $this->getJson('/api/public/kos?lat=-6.9&lng=107.6')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kos Dekat');
    }

    public function test_featured_listings_require_an_approved_unexpired_promotion(): void
    {
        $featuredId = $this->createKos(['name' => 'Kos Promosi', 'slug' => 'kos-promosi']);
        $expiredId = $this->createKos(['name' => 'Kos Lama', 'slug' => 'kos-lama']);
        $rejectedId = $this->createKos(['name' => 'Kos Ditolak', 'slug' => 'kos-ditolak']);

        $this->createPromotion($featuredId, 'approved', now()->addDay());
        $this->createPromotion($expiredId, 'approved', now()->subDay());
        $this->createPromotion($rejectedId, 'rejected', now()->addDay());

        $this->getJson('/api/public/kos/featured')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $featuredId);
    }

    public function test_public_kos_details_include_rules_facilities_and_room_types(): void
    {
        $kosId = $this->createKos([
            'rules' => 'Tidak boleh merokok.',
            'facilities' => json_encode(['Wi-Fi', 'Dapur']),
        ]);
        $roomTypeId = $this->createRoomType($kosId);
        $this->createRoom($kosId, $roomTypeId, 'A1', 'available');

        $this->getJson('/api/public/kos/kos-contoh')
            ->assertOk()
            ->assertJsonPath('data.rules', 'Tidak boleh merokok.')
            ->assertJsonPath('data.facilities.0', 'Wi-Fi')
            ->assertJsonPath('data.room_types.0.price_monthly', 1500000)
            ->assertJsonPath('data.room_types.0.available_rooms', 1)
            ->assertJsonPath('data.photos', []);
    }

    public function test_invalid_public_filters_are_rejected_and_missing_campuses_return_not_found(): void
    {
        $this->getJson('/api/public/kos?lat=91&lng=0')->assertUnprocessable();
        $this->getJson('/api/public/kos?campus_id=999')->assertNotFound();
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
            'district' => 'Coblong',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'gender_type' => 'campur',
            'facilities' => '[]',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function createRoomType(int $kosId): int
    {
        return (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Kamar Standar',
            'price_monthly' => 1500000,
            'size_m2' => 14,
            'description' => 'Kamar dengan jendela.',
            'created_at' => now(),
        ]);
    }

    private function createRoom(int $kosId, int $roomTypeId, string $number, string $status): int
    {
        return (int) DB::table('rooms')->insertGetId([
            'kos_id' => $kosId,
            'room_type_id' => $roomTypeId,
            'number' => $number,
            'status' => $status,
            'created_at' => now(),
        ]);
    }

    private function createActiveTenancy(int $kosId, int $roomId): int
    {
        return (int) DB::table('tenancies')->insertGetId([
            'kos_id' => $kosId,
            'room_id' => $roomId,
            'user_id' => User::factory()->create()->id,
            'start_date' => now()->toDateString(),
            'monthly_price' => 1500000,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPromotion(int $kosId, string $status, mixed $expiresAt): void
    {
        DB::table('kos_promotions')->insert([
            'kos_id' => $kosId,
            'owner_id' => 1,
            'amount' => 50000,
            'duration_days' => 30,
            'proof_file' => 'proof-file.webp',
            'status' => $status,
            'created_at' => now(),
            'expires_at' => $expiresAt,
        ]);
    }
}
