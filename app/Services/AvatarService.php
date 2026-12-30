<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AvatarService
{
    public function replace(User $user, UploadedFile $photo, string $column = 'avatar_file'): string
    {
        $extension = match (strtolower((string) $photo->getMimeType())) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Format foto harus JPG, PNG, atau WEBP.'),
        };
        $file = bin2hex(random_bytes(16)).'.'.$extension;
        $path = 'avatars/'.$file;
        $disk = Storage::disk('local');

        if ($photo->storeAs('avatars', $file, 'local') === false) {
            throw new RuntimeException('Foto profil gagal disimpan.');
        }

        $persisted = false;

        try {
            $previous = DB::transaction(function () use ($user, $file, $column): ?string {
                $previous = DB::table('users')
                    ->where('id', $user->id)
                    ->lockForUpdate()
                    ->value($column);

                $updated = DB::table('users')
                    ->where('id', $user->id)
                    ->update([$column => $file]);

                if ($updated !== 1) {
                    throw new RuntimeException('Profil pengguna tidak ditemukan.');
                }

                return is_string($previous) ? $previous : null;
            });
            $persisted = true;
        } finally {
            if (! $persisted && $disk->exists($path) && ! $disk->delete($path)) {
                Log::error('Failed to remove an uncommitted avatar upload.', ['path' => $path]);
            }
        }

        if ($previous !== null
            && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $previous) === 1
            && $disk->exists('avatars/'.$previous)
            && ! $disk->delete('avatars/'.$previous)) {
            Log::warning('Failed to remove a replaced avatar.', ['file' => $previous]);
        }

        return '/api/public/avatars/'.$file;
    }
}


