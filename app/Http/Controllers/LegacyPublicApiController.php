<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class LegacyPublicApiController extends Controller
{
    public function photo(string $file): SymfonyResponse
    {
        abort_unless(preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $file) === 1, 404);

        $localPath = 'kos-photos/'.$file;
        $localDisk = Storage::disk('local');
        if ($localDisk->exists($localPath)) {
            $contentType = strtolower((string) $localDisk->mimeType($localPath));
            abort_unless(in_array($contentType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

            return response()->file($localDisk->path($localPath), [
                'Content-Type' => $contentType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=604800, immutable',
            ]);
        }

        abort(404);
    }

    public function avatar(string $file): SymfonyResponse
    {
        abort_unless(preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $file) === 1, 404);

        $localPath = 'avatars/'.$file;
        $localDisk = Storage::disk('local');
        if ($localDisk->exists($localPath)) {
            $contentType = strtolower((string) $localDisk->mimeType($localPath));
            abort_unless(in_array($contentType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

            return response()->file($localDisk->path($localPath), [
                'Content-Type' => $contentType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=604800, immutable',
            ]);
        }

        abort(404);
    }
}
