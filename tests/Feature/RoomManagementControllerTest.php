<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoomManagementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_room_types_rooms_and_status(): void
    {
        $kosId = $this->createKos();
        $owner = $this->addMember($kosId, 'owner');

        $this->actingAs($owner)
            ->get("/kos/{$kosId}/rooms")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rooms')
                ->where('kosId', $kosId)
                ->where('role', 'owner'));

        $typeId = (int) $this->postJson("/api/kos/{$kosId}/room-types", [
            'name' => 'Standar',
            'price_monthly' => 1500000,
            'size_m2' => 14,
        ])->assertCreated()->json('data.id');

        $roomId = (int) $this->postJson("/api/kos/{$kosId}/rooms", [
            'room_type_id' => $typeId,
            'number' => 'A1',
            'floor' => 1,
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/kos/{$kosId}/room-types")
            ->assertOk()
            ->assertJsonPath('data.0.room_count', 1);
        $this->getJson("/api/kos/{$kosId}/rooms")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'available')
            ->assertJsonPath('data.0.type_name', 'Standar');

        $this->patchJson("/api/kos/{$kosId}/rooms/{$roomId}", ['status' => 'maintenance'])
            ->assertNoContent();
        $this->getJson("/api/kos/{$kosId}/rooms")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'maintenance');
        $this->deleteJson("/api/kos/{$kosId}/room-types/{$typeId}")->assertStatus(409);
    }

    public function test_manager_can_manage_rooms_but_not_room_types_and_cannot_cross_kos(): void
    {
        $kosId = $this->createKos();
        $otherKosId = $this->createKos('kos-lain');
        $manager = $this->addMember($kosId, 'manager');
        $roomTypeId = $this->createRoomType($kosId);

        $this->actingAs($manager)
            ->postJson("/api/kos/{$kosId}/room-types", [
                'name' => 'Premium',
                'price_monthly' => 2000000,
            ])
            ->assertForbidden();

        $this->postJson("/api/kos/{$kosId}/rooms", [
            'room_type_id' => $roomTypeId,
            'number' => 'B1',
        ])->assertCreated();

        $this->getJson("/api/kos/{$otherKosId}/rooms")->assertForbidden();
    }

    public function test_dashboard_lists_only_the_signed_in_users_kos_memberships(): void
    {
        $ownKosId = $this->createKos();
        $otherKosId = $this->createKos('kos-lain');
        $user = $this->addMember($ownKosId, 'owner');
        $this->addMember($otherKosId, 'manager');

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('kos', 1)
                ->where('kos.0.id', $ownKosId)
                ->where('kos.0.role', 'owner'));
    }

    public function test_rooms_reject_invalid_types_duplicate_numbers_and_active_room_status_changes(): void
    {
        $kosId = $this->createKos();
        $owner = $this->addMember($kosId, 'owner');
        $roomTypeId = $this->createRoomType($kosId);

        $this->actingAs($owner);
        $this->postJson("/api/kos/{$kosId}/rooms", [
            'room_type_id' => 999,
            'number' => 'A1',
        ])->assertUnprocessable();

        $roomId = (int) $this->postJson("/api/kos/{$kosId}/rooms", [
            'room_type_id' => $roomTypeId,
            'number' => 'A1',
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/kos/{$kosId}/rooms", [
            'room_type_id' => $roomTypeId,
            'number' => 'A1',
        ])->assertStatus(409);

        $resident = User::factory()->create();
        $this->createActiveTenancy($kosId, $roomId, $resident);
        $this->patchJson("/api/kos/{$kosId}/rooms/{$roomId}", ['status' => 'maintenance'])
            ->assertStatus(409);
        $this->patchJson("/api/kos/{$kosId}/rooms/{$roomId}", ['status' => 'occupied'])
            ->assertUnprocessable();
    }

    private function createKos(string $slug = 'kos-contoh'): int
    {
        return (int) DB::table('kos')->insertGetId([
            'name' => $slug === 'kos-contoh' ? 'Kos Contoh' : 'Kos Lain',
            'slug' => $slug,
            'address' => 'Jl. Contoh 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'facilities' => '[]',
            'status' => 'verified',
            'is_listed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addMember(int $kosId, string $role): User
    {
        $user = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $user->id,
            'role' => $role,
            'created_at' => now(),
        ]);

        return $user;
    }

    private function createRoomType(int $kosId): int
    {
        return (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Standar',
            'price_monthly' => 1500000,
            'created_at' => now(),
        ]);
    }

    private function createActiveTenancy(int $kosId, int $roomId, User $resident): void
    {
        DB::table('tenancies')->insert([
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
}
