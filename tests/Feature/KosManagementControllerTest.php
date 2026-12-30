<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KosManagementControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-02-11 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_owner_can_read_and_update_kos_details_but_manager_cannot(): void
    {
        [$kosId, $owner, $manager, $resident] = $this->createKos();

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}")
            ->assertOk()
            ->assertJsonPath('data.kos.name', 'Kos Manajemen')
            ->assertJsonPath('data.kos.facilities.0', 'WiFi')
            ->assertJsonPath('data.role', 'owner');
        $this->get("/kos/{$kosId}/settings")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('KosSettings'));

        $this->putJson("/api/kos/{$kosId}", $this->kosInput([
            'name' => 'Kos Diperbarui',
            'facilities' => ['WiFi', 'wifi', 'Laundry'],
            'latitude' => -6.9,
            'longitude' => 107.6,
        ]))->assertNoContent();
        $this->assertDatabaseHas('kos', [
            'id' => $kosId,
            'name' => 'Kos Diperbarui',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'facilities' => '["WiFi","Laundry"]',
        ]);
        $this->actingAs($manager)
            ->putJson("/api/kos/{$kosId}", $this->kosInput())
            ->assertForbidden();
        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}")
            ->assertForbidden();
    }

    public function test_owner_can_list_and_remove_only_managers(): void
    {
        [$kosId, $owner, $manager] = $this->createKos();

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/members")
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->get("/kos/{$kosId}/members")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('KosMembers'));
        $this->actingAs($manager)
            ->getJson("/api/kos/{$kosId}/members")
            ->assertForbidden();
        $this->actingAs($owner)
            ->deleteJson("/api/kos/{$kosId}/members/{$manager->id}")
            ->assertNoContent();
        $this->assertDatabaseMissing('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $manager->id,
        ]);
        $this->deleteJson("/api/kos/{$kosId}/members/{$owner->id}")
            ->assertConflict();
    }

    public function test_global_dashboard_counts_unread_and_staff_actions_per_kos(): void
    {
        [$kosId, $owner] = $this->createKos();
        DB::table('notifications')->insert([
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'chat',
            'title' => 'Obrolan baru',
            'body' => 'Ada pesan baru.',
            'link' => "/kos/{$kosId}/chat",
            'qty' => 3,
            'is_read' => false,
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('kos.0.alert_count', 3));
    }

    public function test_staff_summary_matches_billing_and_occupancy_records(): void
    {
        [$kosId, $owner, , $resident, $roomId] = $this->createKos();
        $tenancyId = (int) DB::table('tenancies')->insertGetId([
            'kos_id' => $kosId,
            'room_id' => $roomId,
            'user_id' => $resident->id,
            'start_date' => '2026-02-01',
            'lease_type' => 'monthly',
            'due_day' => 5,
            'monthly_price' => 1500000,
            'deposit_amount' => 0,
            'deposit_status' => 'none',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = (int) DB::table('invoices')->insertGetId([
            'kos_id' => $kosId,
            'tenancy_id' => $tenancyId,
            'period' => '2026-02-01',
            'amount' => 1500000,
            'due_date' => '2026-02-01',
            'status' => 'partial',
            'created_at' => now(),
        ]);
        DB::table('payments')->insert([
            'kos_id' => $kosId,
            'invoice_id' => $invoiceId,
            'amount' => 250000,
            'method' => 'cash',
            'status' => 'confirmed',
            'confirmed_by' => $owner->id,
            'confirmed_at' => now(),
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/summary")
            ->assertOk()
            ->assertJsonPath('data.rooms_total', 1)
            ->assertJsonPath('data.rooms_occupied', 1)
            ->assertJsonPath('data.expected_this_month', 1500000)
            ->assertJsonPath('data.collected_this_month', 250000)
            ->assertJsonPath('data.overdue_count', 1)
            ->assertJsonPath('data.pending_invoices', 1)
            ->assertJsonPath('data.monthly.5.period', '2026-02')
            ->assertJsonPath('data.monthly.5.expected', 1500000)
            ->assertJsonPath('data.monthly.5.collected', 250000);
    }

    private function createKos(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Manajemen',
            'slug' => 'kos-manajemen-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Manajemen 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'facilities' => '["WiFi"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $manager = User::factory()->create(['email_verified_at' => now()]);
        $resident = User::factory()->create(['email_verified_at' => now()]);
        DB::table('kos_members')->insert([
            [
                'kos_id' => $kosId,
                'user_id' => $owner->id,
                'role' => 'owner',
                'created_at' => now(),
            ],
            [
                'kos_id' => $kosId,
                'user_id' => $manager->id,
                'role' => 'manager',
                'created_at' => now(),
            ],
            [
                'kos_id' => $kosId,
                'user_id' => $resident->id,
                'role' => 'resident',
                'created_at' => now(),
            ],
        ]);
        $typeId = (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Standar',
            'price_monthly' => 1200000,
            'created_at' => now(),
        ]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'kos_id' => $kosId,
            'room_type_id' => $typeId,
            'number' => 'R1',
            'status' => 'occupied',
            'created_at' => now(),
        ]);

        return [$kosId, $owner, $manager, $resident, $roomId];
    }

    private function kosInput(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Kos Manajemen',
            'description' => 'Deskripsi kos.',
            'address' => 'Jl. Manajemen 1',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'gender_type' => 'campur',
            'village' => 'Dago',
            'postal_code' => '40135',
            'rental_periods' => ['monthly'],
            'rules' => 'Aturan kos.',
            'facilities' => ['WiFi'],
            'contact_phone' => '08123456789',
            'latitude' => null,
            'longitude' => null,
        ], $overrides);
    }
}
