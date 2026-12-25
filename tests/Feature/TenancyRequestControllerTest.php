<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenancyRequestControllerTest extends TestCase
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

    public function test_fixed_lease_renewal_blocks_overdue_invoices_unless_staff_uses_override(): void
    {
        [$kosId, $roomId, $owner, $resident] = $this->createKosWithRoom();
        $tenancyId = $this->createTenancy($kosId, $roomId, $owner, $resident, 'fixed');

        $requestId = $this->actingAs($resident)
            ->postJson("/api/kos/{$kosId}/my/requests", [
                'type' => 'renew',
                'months' => 2,
            ])
            ->assertCreated()
            ->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'request',
            'title' => 'Pengajuan menunggu persetujuan · Kos Requests',
            'link' => "/kos/{$kosId}/approvals",
        ]);
        $this->postJson("/api/kos/{$kosId}/my/requests", [
            'type' => 'renew',
            'months' => 2,
        ])->assertConflict();

        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/requests/{$requestId}/decide", [
                'approve' => true,
                'proposed_price' => 1500000,
            ])
            ->assertConflict();

        $this->postJson("/api/kos/{$kosId}/requests/{$requestId}/decide", [
            'approve' => true,
            'proposed_price' => 1500000,
            'override' => true,
        ])->assertNoContent();

        $this->assertDatabaseHas('tenancies', [
            'id' => $tenancyId,
            'end_date' => '2027-07-01',
            'monthly_price' => 1500000,
            'status' => 'active',
        ]);
        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}/my/requests")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.proposed_price', 1500000);
    }

    public function test_monthly_resident_can_request_checkout_and_staff_approval_does_not_end_lease(): void
    {
        [$kosId, $roomId, $owner, $resident] = $this->createKosWithRoom();
        $tenancyId = $this->createTenancy($kosId, $roomId, $owner, $resident, 'monthly');

        $this->get("/kos/{$kosId}/approvals")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TenantRequests'));
        $this->actingAs($resident)
            ->get("/kos/{$kosId}/approvals")
            ->assertForbidden();

        $this->actingAs($resident)
            ->postJson("/api/kos/{$kosId}/my/requests", [
                'type' => 'checkout',
                'end_date' => '2026-11-30',
            ])
            ->assertUnprocessable();
        $requestId = $this->postJson("/api/kos/{$kosId}/my/requests", [
            'type' => 'checkout',
            'end_date' => '2026-12-20',
        ])->assertCreated()->json('data.id');

        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/requests/{$requestId}/decide", [
                'approve' => true,
                'note' => 'Silakan koordinasikan tanggal pindah.',
            ])
            ->assertNoContent();

        $this->assertDatabaseHas('tenancies', [
            'id' => $tenancyId,
            'status' => 'active',
            'end_date' => '2026-12-20',
        ]);
        $this->assertDatabaseHas('tenancy_requests', [
            'id' => $requestId,
            'status' => 'approved',
            'note' => 'Silakan koordinasikan tanggal pindah.',
        ]);
    }

    private function createKosWithRoom(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Requests',
            'slug' => 'kos-requests-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Requests 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::factory()->create();
        $resident = User::factory()->create();
        DB::table('kos_members')->insert([
            [
                'kos_id' => $kosId,
                'user_id' => $owner->id,
                'role' => 'owner',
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
            'status' => 'available',
            'created_at' => now(),
        ]);

        return [$kosId, $roomId, $owner, $resident];
    }

    private function createTenancy(
        int $kosId,
        int $roomId,
        User $owner,
        User $resident,
        string $leaseType,
    ): int {
        $months = $leaseType === 'fixed' ? 6 : 0;

        return (int) $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-11-01',
                'lease_type' => $leaseType,
                'months' => $months,
                'due_day' => 5,
                'deposit_amount' => 0,
            ])
            ->assertCreated()
            ->json('data.id');
    }
}
