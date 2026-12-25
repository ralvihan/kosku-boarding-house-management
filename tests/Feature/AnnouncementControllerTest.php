<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnnouncementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_resident_can_read_announcements_but_only_staff_can_manage_them(): void
    {
        [$kosId, $owner, $resident] = $this->createKos();
        $manager = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);
        $announcementId = $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/announcements", [
                'title' => 'Jadwal bersih-bersih',
                'body' => "Sabtu pagi\nArea dapur",
            ])
            ->assertCreated()
            ->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $manager->id,
            'kos_id' => $kosId,
            'type' => 'announcement',
            'title' => 'Pengumuman baru · Kos Pengumuman',
            'body' => 'Jadwal bersih-bersih',
            'link' => "/kos/{$kosId}/announcements",
        ]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $owner->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $resident->id]);

        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}/announcements")
            ->assertOk()
            ->assertJsonPath('data.0.id', $announcementId)
            ->assertJsonPath('data.0.title', 'Jadwal bersih-bersih')
            ->assertJsonPath('data.0.author', $owner->name)
            ->assertJsonPath('data.0.edit_history', []);
        $this->get("/kos/{$kosId}/announcements")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Announcements'));
        $this->postJson("/api/kos/{$kosId}/announcements", [
            'title' => 'Penghuni tidak boleh menulis',
            'body' => 'Ditolak di server.',
        ])->assertForbidden();

        $this->actingAs($owner)
            ->putJson("/api/kos/{$kosId}/announcements/{$announcementId}", [
                'title' => 'Jadwal kebersihan',
                'body' => 'Diperbarui oleh pemilik.',
            ])
            ->assertNoContent();
        $this->actingAs($resident)
            ->getJson("/api/kos/{$kosId}/announcements")
            ->assertOk()
            ->assertJsonPath('data.0.edit_history.0.editor', $owner->name)
            ->assertJsonPath('data.0.edit_history.0.previous_title', 'Jadwal bersih-bersih')
            ->assertJsonPath('data.0.edit_history.0.previous_body', "Sabtu pagi\nArea dapur");
        $this->deleteJson("/api/kos/{$kosId}/announcements/{$announcementId}")
            ->assertForbidden();
    }

    public function test_announcement_updates_and_deletes_are_scoped_to_the_kos(): void
    {
        [$kosId, $owner] = $this->createKos();
        [$otherKosId, $otherOwner] = $this->createKos();
        $announcementId = $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/announcements", [
                'title' => 'Informasi',
                'body' => 'Isi pengumuman.',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($otherOwner)
            ->putJson("/api/kos/{$otherKosId}/announcements/{$announcementId}", [
                'title' => 'Tidak boleh lintas kos',
                'body' => 'Isi.',
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->putJson("/api/kos/{$kosId}/announcements/{$announcementId}", [
                'title' => 'Informasi diperbarui',
                'body' => 'Isi baru.',
            ])
            ->assertNoContent();
        $this->deleteJson("/api/kos/{$kosId}/announcements/{$announcementId}")
            ->assertNoContent();
        $this->assertDatabaseMissing('announcements', ['id' => $announcementId]);
        $this->assertDatabaseMissing('announcement_edits', [
            'announcement_id' => $announcementId,
        ]);
    }

    private function createKos(): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Pengumuman',
            'slug' => 'kos-pengumuman-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Pengumuman 1',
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

        return [$kosId, $owner, $resident];
    }
}
