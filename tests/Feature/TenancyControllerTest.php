<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenancyControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_tenancy_and_first_invoice_in_one_flow(): void
    {
        [$kosId, $roomId, $owner] = $this->createKosWithRooms();
        $resident = User::factory()->create(['name' => 'Raihan Alvian']);

        $tenancyId = $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-12-01',
                'lease_type' => 'fixed',
                'months' => 6,
                'due_day' => 5,
                'monthly_price' => null,
                'deposit_amount' => 500000,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->assertDatabaseHas('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $resident->id,
            'role' => 'resident',
        ]);
        $this->assertDatabaseHas('tenancies', [
            'id' => $tenancyId,
            'room_id' => $roomId,
            'user_id' => $resident->id,
            'status' => 'active',
            'monthly_price' => 1200000,
            'deposit_status' => 'held',
            'end_date' => '2027-06-01',
        ]);
        $this->assertDatabaseHas('rooms', ['id' => $roomId, 'status' => 'occupied']);
        $this->assertDatabaseHas('invoices', [
            'tenancy_id' => $tenancyId,
            'period' => '2026-12-01',
            'due_date' => '2026-12-01',
            'amount' => 1200000,
            'status' => 'unpaid',
        ]);

        $this->getJson("/api/kos/{$kosId}/tenancies")
            ->assertOk()
            ->assertJsonPath('data.0.resident_name', 'Raihan Alvian');
        $this->get("/kos/{$kosId}/tenancies")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenancies')
                ->where('canViewDirectory', true)
                ->has('tenancies', 1));
    }

    public function test_tenancy_creation_checks_membership_and_room_tenant_scope(): void
    {
        [$kosId, $roomId] = $this->createKosWithRooms();
        [$otherKosId] = $this->createKosWithRooms();
        $resident = User::factory()->create();

        $this->actingAs(User::factory()->create())
            ->postJson("/api/kos/{$kosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-12-01',
                'lease_type' => 'monthly',
                'months' => 0,
                'due_day' => 5,
                'deposit_amount' => 0,
            ])
            ->assertForbidden();

        $owner = DB::table('kos_members')
            ->where('kos_id', $otherKosId)
            ->first();
        $adminLikeUser = User::findOrFail($owner->user_id);
        $this->actingAs($adminLikeUser)
            ->postJson("/api/kos/{$otherKosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-12-01',
                'lease_type' => 'monthly',
                'months' => 0,
                'due_day' => 5,
                'deposit_amount' => 0,
            ])
            ->assertNotFound();
    }

    public function test_ending_tenancy_releases_room_keeps_debt_and_revokes_last_resident_access(): void
    {
        [$kosId, $roomId, $owner] = $this->createKosWithRooms();
        $resident = User::factory()->create();
        $tenancyId = $this->createTenancy($owner, $kosId, $roomId, $resident);

        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/tenancies/{$tenancyId}/end", [
                'deposit_status' => 'refunded',
            ])
            ->assertOk()
            ->assertJsonPath('data.outstanding_invoices', 1)
            ->assertJsonPath('data.access_revoked', true);

        $this->assertDatabaseHas('tenancies', [
            'id' => $tenancyId,
            'status' => 'ended',
            'deposit_status' => 'refunded',
        ]);
        $this->assertDatabaseHas('rooms', ['id' => $roomId, 'status' => 'available']);
        $this->assertDatabaseHas('invoices', ['tenancy_id' => $tenancyId, 'status' => 'unpaid']);
        $this->assertDatabaseMissing('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $resident->id,
        ]);
        $this->postJson("/api/kos/{$kosId}/tenancies/{$tenancyId}/end", [])
            ->assertConflict();
    }

    public function test_resident_can_hide_directory_identity_while_owner_can_still_see_it(): void
    {
        [$kosId, $roomId, $owner] = $this->createKosWithRooms();
        $resident = User::factory()->create(['name' => 'Raihan Alvian']);
        $this->createTenancy($owner, $kosId, $roomId, $resident);

        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}/residents")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Raihan Alvian');
        $this->getJson("/api/kos/{$kosId}/my/tenancy")
            ->assertOk()
            ->assertJsonPath('data.0.directory_hidden', false);
        $this->patchJson("/api/kos/{$kosId}/my/directory-visibility", ['hidden' => true])
            ->assertNoContent();
        $this->patchJson("/api/kos/{$kosId}/my/directory-visibility", ['hidden' => true])
            ->assertNoContent();
        $this->getJson("/api/kos/{$kosId}/residents")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Raihan Alvian');

        $neighbour = User::factory()->create();
        DB::table('kos_members')->insert(['kos_id' => $kosId, 'user_id' => $neighbour->id, 'role' => 'resident', 'created_at' => now()]);
        $this->actingAs($neighbour)
            ->getJson("/api/kos/{$kosId}/residents")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'R***** A*****');

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/residents")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Raihan Alvian');
    }

    /**
     * @return array{int, int, User}
     */
    private function createKosWithRooms(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Tenancy',
            'slug' => 'kos-tenancy-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Tenancy 1',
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
        $roomTypeId = (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Standar',
            'price_monthly' => 1200000,
            'created_at' => now(),
        ]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'kos_id' => $kosId,
            'room_type_id' => $roomTypeId,
            'number' => 'A1',
            'status' => 'available',
            'created_at' => now(),
        ]);

        return [$kosId, $roomId, $owner];
    }

    private function createTenancy(User $owner, int $kosId, int $roomId, User $resident): int
    {
        return (int) $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-12-01',
                'lease_type' => 'monthly',
                'months' => 0,
                'due_day' => 5,
                'deposit_amount' => 500000,
            ])
            ->assertCreated()
            ->json('data.id');
    }
}
