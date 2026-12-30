<?php

namespace App\Http\Controllers;

use App\Services\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvatarController extends Controller
{
    public function upload(Request $request, AvatarService $avatars): JsonResponse
    {
        $validated = $request->validate([
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $avatarUrl = $avatars->replace($request->user(), $validated['photo']);

        return response()->json(['data' => ['avatar_url' => $avatarUrl]]);
    }

    public function cover(Request $request, AvatarService $avatars): JsonResponse
    {
        $validated = $request->validate([
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $coverUrl = $avatars->replace($request->user(), $validated['photo'], 'cover_file');

        return response()->json(['data' => ['cover_url' => $coverUrl]]);
    }
}
