<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KosRegistrationAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_approve_a_pending_application(): void
    {
        $applicant = User::factory()->create();
        $admin = $this->createAdmin();
        $kosId = $this->submitApplication($applicant);

        $this->actingAs($admin)
            ->get('/admin/kos-requests')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AdminKosRequests')
                ->has('requests', 1)
                ->where('requests.0.kos_id', $kosId)
                ->where('requests.0.email', $applicant->email));

        $requestId = (int) DB::table('kos_registration_requests')
            ->where('kos_id', $kosId)
            ->value('id');
        $this->postJson("/api/admin/kos-requests/{$requestId}/decide", [
            'approve' => true,
            'note' => 'Data sudah diverifikasi.',
        ])->assertNoContent();

        $this->assertDatabaseHas('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $applicant->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('kos_registration_requests', [
            'id' => $requestId,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'review_note' => 'Data sudah diverifikasi.',
        ]);
        $this->assertDatabaseHas('kos', [
            'id' => $kosId,
            'status' => 'verified',
            'is_listed' => true,
        ]);
    }

    public function test_non_admin_cannot_review_and_rejected_application_stays_unlisted(): void
    {
        $applicant = User::factory()->create();
        $kosId = $this->submitApplication($applicant);
        $requestId = (int) DB::table('kos_registration_requests')
            ->where('kos_id', $kosId)
            ->value('id');

        $this->actingAs(User::factory()->create())
            ->get('/admin/kos-requests')
            ->assertForbidden();
        $this->postJson("/api/admin/kos-requests/{$requestId}/decide", [
            'approve' => true,
        ])->assertForbidden();

        $admin = $this->createAdmin();
        $this->actingAs($admin)
            ->postJson("/api/admin/kos-requests/{$requestId}/decide", [
                'approve' => false,
                'note' => 'Informasi belum lengkap.',
            ])
            ->assertNoContent();

        $this->assertDatabaseMissing('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $applicant->id,
        ]);
        $this->assertDatabaseHas('kos', [
            'id' => $kosId,
            'status' => 'rejected',
            'is_listed' => false,
        ]);
    }

    public function test_pending_application_cannot_be_decided_twice_or_by_its_applicant(): void
    {
        $applicant = User::factory()->create();
        $kosId = $this->submitApplication($applicant);
        $requestId = (int) DB::table('kos_registration_requests')
            ->where('kos_id', $kosId)
            ->value('id');

        $this->actingAs($this->createAdmin())
            ->postJson("/api/admin/kos-requests/{$requestId}/decide", [
                'approve' => true,
            ])
            ->assertNoContent();
        $this->postJson("/api/admin/kos-requests/{$requestId}/decide", [
            'approve' => false,
        ])->assertConflict();

        $selfApplicationId = $this->submitApplication($applicant, 'Kos Pemohon');
        $selfRequestId = (int) DB::table('kos_registration_requests')
            ->where('kos_id', $selfApplicationId)
            ->value('id');
        $this->actingAs($applicant)
            ->postJson("/api/admin/kos-requests/{$selfRequestId}/decide", [
                'approve' => true,
            ])
            ->assertForbidden();
    }

    private function createAdmin(): User
    {
        $admin = User::factory()->create();
        DB::table('users')->where('id', $admin->id)->update(['is_super_admin' => true]);
        $admin->refresh();

        return $admin;
    }

    private function submitApplication(User $applicant, string $name = 'Kos Tinjau'): int
    {
        $response = $this->actingAs($applicant)->postJson('/api/kos', [
            'district' => 'Coblong',
            'village' => 'Dago',
            'postal_code' => '40135',
            'rental_periods' => ['monthly'],
            'gender_type' => 'campur',
            'name' => $name,
            'address' => 'Jl. Tinjau 1',
            'city' => 'Bandung',
        ])->assertCreated();

        return (int) $response->json('data.id');
    }
}
