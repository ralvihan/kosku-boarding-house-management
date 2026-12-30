<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KosRegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_kos_registration_creates_a_pending_application_without_owner_access(): void
    {
        $applicant = User::factory()->create();
        $admin = User::factory()->create(['is_super_admin' => true]);

        $response = $this->actingAs($applicant)->postJson('/api/kos', [
            'district' => 'Coblong',
            'village' => 'Dago',
            'postal_code' => '40135',
            'rental_periods' => ['monthly'],
            'name' => 'Kos Cempaka',
            'address' => 'Jl. Cempaka 10',
            'city' => 'Bandung',
            'gender_type' => 'putri',
            'facilities' => ['Wi-Fi', 'wi-fi', ' ', 'Dapur'],
        ])->assertCreated();

        $kosId = (int) $response->json('data.id');
        $kos = DB::table('kos')->where('id', $kosId)->first();

        $this->assertSame('pending', $kos->status);
        $this->assertSame(0, (int) $kos->is_listed);
        $this->assertSame(['Wi-Fi', 'Dapur'], json_decode($kos->facilities, true));
        $this->assertDatabaseHas('kos_registration_requests', [
            'kos_id' => $kosId,
            'applicant_id' => $applicant->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $applicant->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'request',
            'title' => 'Pengajuan kos baru',
            'body' => "Kos #{$kosId} menunggu verifikasi.",
            'link' => '/admin/kos-requests',
        ]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $applicant->id]);
    }

    public function test_registration_validates_coordinate_pairs_and_business_fields(): void
    {
        $applicant = User::factory()->create();

        $this->actingAs($applicant)
            ->postJson('/api/kos', [
                'district' => 'Coblong',
                'village' => 'Dago',
                'postal_code' => '40135',
                'rental_periods' => ['monthly'],
                'gender_type' => 'campur',
                'name' => 'Kos Cempaka',
                'address' => 'Jl. Cempaka 10',
                'city' => 'Bandung',
                'latitude' => -6.9,
            ])
            ->assertUnprocessable();

        $this->postJson('/api/kos', [
            'district' => 'Coblong',
            'village' => 'Dago',
            'postal_code' => '40135',
            'rental_periods' => ['monthly'],
            'gender_type' => 'campur',
            'name' => 'Kos Cempaka',
            'address' => 'Jl. Cempaka 10',
            'city' => 'Bandung',
            'latitude' => -6.9,
            'longitude' => 107.6,
        ])->assertCreated();
    }

    public function test_owner_can_issue_single_use_manager_invites(): void
    {
        $kosId = $this->createKos();
        $owner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);

        $code = $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/invites")
            ->assertCreated()
            ->json('data.code');
        $this->assertMatchesRegularExpression('/\A[A-F0-9]{10}\z/', $code);

        $manager = User::factory()->create();
        $this->actingAs($manager)
            ->postJson('/api/invites/accept', ['code' => strtolower($code)])
            ->assertCreated()
            ->assertJsonPath('data.id', $kosId);
        $this->assertDatabaseHas('kos_members', [
            'kos_id' => $kosId,
            'user_id' => $manager->id,
            'role' => 'manager',
        ]);
        $this->assertDatabaseHas('kos_invites', [
            'code' => $code,
            'used_by' => $manager->id,
        ]);

        $this->postJson('/api/invites/accept', ['code' => $code])->assertUnprocessable();
    }

    public function test_only_owner_can_issue_invites_and_requests_are_private_to_applicant(): void
    {
        $kosId = $this->createKos();
        $manager = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        $this->actingAs($manager)
            ->postJson("/api/kos/{$kosId}/invites")
            ->assertForbidden();

        $applicant = User::factory()->create();
        $this->actingAs($applicant)->postJson('/api/kos', [
            'district' => 'Coblong',
            'village' => 'Dago',
            'postal_code' => '40135',
            'rental_periods' => ['monthly'],
            'gender_type' => 'campur',
            'name' => 'Kos Pengajuan',
            'address' => 'Jl. Uji 1',
            'city' => 'Depok',
        ])->assertCreated();
        $this->actingAs($manager)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('requests', 0));
    }

    private function createKos(): int
    {
        return (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Contoh',
            'slug' => 'kos-contoh',
            'address' => 'Jl. Contoh 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
