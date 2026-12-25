<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KosPhotoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_applicant_can_upload_an_allowlisted_photo_served_by_laravel(): void
    {
        Storage::fake('local');
        $kosId = $this->createKos();
        $applicant = User::factory()->create();
        DB::table('kos_registration_requests')->insert([
            'kos_id' => $kosId,
            'applicant_id' => $applicant->id,
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($applicant)->post("/api/me/kos/{$kosId}/photos", [
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertCreated();
        $photo = $response->json('data');
        $fileName = basename($photo['url']);

        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\.jpg\z/', $fileName);
        $this->assertDatabaseHas('kos_photos', [
            'id' => $photo['id'],
            'kos_id' => $kosId,
            'file_name' => $fileName,
        ]);
        Storage::disk('local')->assertExists('kos-photos/'.$fileName);

        $this->get('/api/public/kos-photos/'.$fileName)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_member_photo_upload_is_scoped_and_deletion_removes_the_local_file(): void
    {
        Storage::fake('local');
        $kosId = $this->createKos();
        $owner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->post("/api/kos/{$kosId}/photos", [
                'photo' => UploadedFile::fake()->image('blocked.jpg'),
            ])
            ->assertForbidden();

        $photo = $this->actingAs($owner)
            ->post("/api/kos/{$kosId}/photos", [
                'photo' => UploadedFile::fake()->image('cover.jpg'),
            ])
            ->assertCreated()
            ->json('data');
        $fileName = basename($photo['url']);

        $this->deleteJson("/api/kos/{$kosId}/photos/{$photo['id']}")
            ->assertNoContent();
        Storage::disk('local')->assertMissing('kos-photos/'.$fileName);
        $this->assertDatabaseMissing('kos_photos', ['id' => $photo['id']]);
    }

    public function test_photo_upload_enforces_the_eight_photo_limit(): void
    {
        Storage::fake('local');
        $kosId = $this->createKos();
        $owner = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);
        $existingPhotos = [];
        for ($order = 1; $order <= 8; $order++) {
            $existingPhotos[] = [
                'kos_id' => $kosId,
                'url' => '/legacy-photo-'.$order.'.jpg',
                'sort_order' => $order,
                'created_at' => now(),
            ];
        }
        DB::table('kos_photos')->insert($existingPhotos);

        $this->actingAs($owner)
            ->post("/api/kos/{$kosId}/photos", [
                'photo' => UploadedFile::fake()->image('ninth.jpg'),
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('kos_photos', 8);
    }

    private function createKos(): int
    {
        return (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Foto',
            'slug' => 'kos-foto',
            'address' => 'Jl. Foto 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'pending',
            'is_listed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
