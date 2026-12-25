<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegacyPublicApiProxyTest extends TestCase
{
    public function test_photo_is_served_from_allowlisted_laravel_storage(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put(
            'kos-photos/'.str_repeat('a', 32).'.webp',
            base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEALmk0mk0iIiIiIgBoSygABc6AACQ='),
        );

        $this->get('/api/public/kos-photos/'.str_repeat('a', 32).'.webp')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_photo_proxy_rejects_non_image_extensions(): void
    {
        $this->get('/api/public/kos-photos/'.str_repeat('a', 32).'.svg')->assertNotFound();
    }

    public function test_avatar_is_served_from_allowlisted_laravel_storage(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put(
            'avatars/'.str_repeat('b', 32).'.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII='),
        );

        $this->get('/api/public/avatars/'.str_repeat('b', 32).'.png')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/api/public/avatars/'.str_repeat('b', 32).'.svg')->assertNotFound();
    }

    public function test_avatar_is_served_from_laravel_storage_before_using_the_legacy_proxy(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put(
            'avatars/'.str_repeat('c', 32).'.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII='),
        );
        $this->get('/api/public/avatars/'.str_repeat('c', 32).'.png')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
