<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatControllerTest extends TestCase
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

    public function test_active_resident_and_staff_can_chat_and_unread_messages_are_grouped(): void
    {
        [$kosId, $roomId, $owner, $resident] = $this->createKos();
        $this->createActiveTenancy($kosId, $roomId, $owner, $resident);

        $firstId = $this->actingAs($resident)
            ->postJson("/api/kos/{$kosId}/chat", ['body' => "  Halo, pemilik!\n  "])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Halo, pemilik!')
            ->assertJsonPath('data.sender_role', 'resident')
            ->json('data.id');
        $secondId = $this->postJson("/api/kos/{$kosId}/chat", ['body' => 'Pesan kedua'])
            ->assertCreated()
            ->json('data.id');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'chat',
            'qty' => 2,
            'is_read' => false,
        ]);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $resident->id,
            'kos_id' => $kosId,
            'type' => 'chat',
        ]);

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/chat?limit=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $secondId);
        $this->getJson("/api/kos/{$kosId}/chat?before_id={$secondId}&limit=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $firstId);
        $this->getJson("/api/kos/{$kosId}/chat?after_id={$firstId}&limit=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $secondId);

        $this->postJson("/api/kos/{$kosId}/chat/read")->assertNoContent();
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'chat',
            'is_read' => true,
        ]);
    }

    public function test_resident_without_active_tenancy_cannot_read_or_send_chat(): void
    {
        [$kosId, , , $resident] = $this->createKos();

        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}/chat")
            ->assertForbidden();
        $this->postJson("/api/kos/{$kosId}/chat", ['body' => 'No access'])
            ->assertForbidden();
        $this->get("/kos/{$kosId}/chat")->assertForbidden();
    }

    public function test_chat_page_is_rendered_for_authorized_members(): void
    {
        [$kosId, , $owner] = $this->createKos();

        $this->actingAs($owner)
            ->get("/kos/{$kosId}/chat")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Chat')
                ->where('kosId', $kosId)
                ->where('kosName', 'Kos Obrolan'));
    }

    private function createKos(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Obrolan',
            'slug' => 'kos-obrolan-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Obrolan 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::factory()->create(['email_verified_at' => now()]);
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

    private function createActiveTenancy(int $kosId, int $roomId, User $owner, User $resident): void
    {
        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/tenancies", [
                'room_id' => $roomId,
                'resident_email' => $resident->email,
                'start_date' => '2026-02-01',
                'lease_type' => 'monthly',
                'months' => 0,
                'due_day' => 5,
                'deposit_amount' => 0,
            ])
            ->assertCreated();
    }
}
