<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class KosPhotoService
{
    /**
     * @return array<int, array{id: int, url: string}>
     */
    public function list(int $kosId, User $user): array
    {
        $this->authorizeMember($kosId, $user);

        return DB::table('kos_photos')
            ->where('kos_id', $kosId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'file_name', 'url'])
            ->map(static fn (\stdClass $photo): array => [
                'id' => (int) $photo->id,
                'url' => $photo->file_name
                    ? '/api/public/kos-photos/'.$photo->file_name
                    : (string) ($photo->url ?? ''),
            ])
            ->all();
    }

    /**
     * @return array{id: int, url: string}
     */
    public function uploadForMember(int $kosId, User $user, UploadedFile $file): array
    {
        return $this->upload($kosId, $user, $file, allowPendingApplicant: false);
    }

    /**
     * @return array{id: int, url: string}
     */
    public function uploadForApplicant(int $kosId, User $user, UploadedFile $file): array
    {
        return $this->upload($kosId, $user, $file, allowPendingApplicant: true);
    }

    public function delete(int $kosId, int $photoId, User $user): void
    {
        $this->authorizeMember($kosId, $user);
        $photo = DB::table('kos_photos')
            ->where('id', $photoId)
            ->where('kos_id', $kosId)
            ->first(['file_name']);
        abort_if($photo === null, 404, 'Foto kos tidak ditemukan.');

        DB::table('kos_photos')->where('id', $photoId)->where('kos_id', $kosId)->delete();

        $fileName = (string) ($photo->file_name ?? '');
        if (preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $fileName) === 1) {
            Storage::disk('local')->delete('kos-photos/'.$fileName);
        }
    }

    /**
     * @return array{id: int, url: string}
     */
    private function upload(int $kosId, User $user, UploadedFile $file, bool $allowPendingApplicant): array
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        abort_if($extension === null, 422, 'Format foto harus JPG, PNG, atau WEBP.');

        $fileName = bin2hex(random_bytes(16)).'.'.$extension;
        $path = 'kos-photos/'.$fileName;
        $stored = false;

        try {
            $photoId = DB::transaction(function () use ($kosId, $user, $file, $fileName, $allowPendingApplicant, &$stored): int {
                $kosExists = DB::table('kos')->where('id', $kosId)->lockForUpdate()->exists();
                abort_unless($kosExists, 404, 'Kos tidak ditemukan.');

                if ($allowPendingApplicant && $this->isPendingApplicant($kosId, $user)) {
                    // Pending applicants may attach photos before approval.
                } else {
                    $this->authorizeMember($kosId, $user);
                }

                $photoCount = DB::table('kos_photos')->where('kos_id', $kosId)->count();
                abort_if($photoCount >= 8, 409, 'Maksimal 8 foto per kos.');

                $storedPath = Storage::disk('local')->putFileAs('kos-photos', $file, $fileName);
                if ($storedPath === false) {
                    throw new RuntimeException('Foto kos gagal disimpan.');
                }
                $stored = true;

                return (int) DB::table('kos_photos')->insertGetId([
                    'kos_id' => $kosId,
                    'file_name' => $fileName,
                    'url' => '',
                    'sort_order' => $photoCount + 1,
                    'created_at' => now(),
                ]);
            });
            $stored = false;

            return ['id' => $photoId, 'url' => '/api/public/kos-photos/'.$fileName];
        } finally {
            if ($stored) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    private function authorizeMember(int $kosId, User $user): void
    {
        $hasAccess = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'manager'])
            ->exists();
        abort_unless($hasAccess, 403, 'Kamu tidak bisa mengelola foto kos ini.');
    }

    private function isPendingApplicant(int $kosId, User $user): bool
    {
        return DB::table('kos_registration_requests')
            ->where('kos_id', $kosId)
            ->where('applicant_id', $user->id)
            ->where('status', 'pending')
            ->exists();
    }
}
