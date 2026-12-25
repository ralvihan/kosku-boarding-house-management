<?php

namespace Tests\Feature;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPlatformKosControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_view_all_kos_and_active_promotion_state(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $owner = User::factory()->create(['name' => 'Kos Owner']);
        $applicant = User::factory()->create(['name' => 'Kos Applicant']);
        $featuredKosId = $this->createKos('Kos Featured', now());
        $pendingKosId = $this->createKos('Kos Pending', now()->subDay());

        DB::table('kos_members')->insert([
            'kos_id' => $featuredKosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);
        DB::table('kos_registration_requests')->insert([
            'kos_id' => $pendingKosId,
            'applicant_id' => $applicant->id,
            'status' => 'pending',
            'created_at' => now()->subDay(),
        ]);
        DB::table('kos_promotions')->insert([
            'kos_id' => $featuredKosId,
            'owner_id' => $owner->id,
            'amount' => 50000,
            'duration_days' => 30,
            'proof_file' => str_repeat('a', 32).'.jpg',
            'status' => 'approved',
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
        ]);
        DB::table('kos_promotions')->insert([
            'kos_id' => $featuredKosId,
            'owner_id' => $owner->id,
            'amount' => 50000,
            'duration_days' => 30,
            'proof_file' => str_repeat('b', 32).'.jpg',
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/kos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AdminKosList')
                ->has('kosList', 2)
                ->where('kosList.0.name', 'Kos Featured')
                ->where('kosList.0.contact_name', 'Kos Owner')
                ->where('kosList.0.is_featured', true)
                ->where('kosList.1.name', 'Kos Pending')
                ->where('kosList.1.contact_name', 'Kos Applicant')
                ->where('kosList.1.is_featured', false));

        $this->getJson('/api/admin/kos')
            ->assertOk()
            ->assertJsonPath('data.0.contact_email', $owner->email)
            ->assertJsonPath('data.0.is_featured', true)
            ->assertJsonPath('data.1.contact_name', 'Kos Applicant')
            ->assertJsonPath('data.1.is_featured', false);
        $this->getJson('/api/admin/kos-requests/count')
            ->assertOk()
            ->assertJsonPath('data.count', 2);
    }

    public function test_non_admin_cannot_view_platform_kos_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin/kos')
            ->assertForbidden();
        $this->getJson('/api/admin/kos')->assertForbidden();
        $this->getJson('/api/admin/kos-requests/count')->assertForbidden();
    }

    private function createKos(string $name, DateTimeInterface $createdAt): int
    {
        return (int) DB::table('kos')->insertGetId([
            'name' => $name,
            'slug' => str_replace(' ', '-', strtolower($name)).'-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Kos 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
