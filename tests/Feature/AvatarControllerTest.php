<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_upload_and_replace_an_avatar(): void
    {
        Storage::fake('local');
        $oldAvatar = str_repeat('a', 32).'.png';
        Storage::disk('local')->put('avatars/'.$oldAvatar, 'old-avatar');
        $user = User::factory()->create(['avatar_file' => $oldAvatar]);

        $response = $this->actingAs($user)->postJson('/api/me/avatar', [
            'photo' => UploadedFile::fake()->image('profile.png'),
        ]);

        $response->assertOk()->assertJsonStructure(['data' => ['avatar_url']]);
        $avatarFile = $user->refresh()->avatar_file;

        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\.png\z/', $avatarFile);
        $response->assertJsonPath('data.avatar_url', '/api/public/avatars/'.$avatarFile);
        Storage::disk('local')->assertExists('avatars/'.$avatarFile);
        Storage::disk('local')->assertMissing('avatars/'.$oldAvatar);
    }

    public function test_avatar_upload_rejects_non_image_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/me/avatar', [
                'photo' => UploadedFile::fake()->create('profile.svg', 10, 'image/svg+xml'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNull($user->refresh()->avatar_file);
        Storage::disk('local')->assertDirectoryEmpty('avatars');
    }
}
