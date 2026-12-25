<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\KosPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class KosPhotoController extends Controller
{
    public function index(Request $request, int $kosId, KosPhotoService $photos): JsonResponse
    {
        return response()->json(['data' => $photos->list($kosId, $this->user($request))]);
    }

    public function upload(Request $request, int $kosId, KosPhotoService $photos): JsonResponse
    {
        $input = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $photo = $photos->uploadForMember($kosId, $this->user($request), $input['photo']);

        return response()->json(['data' => $photo], 201);
    }

    public function uploadForApplicant(Request $request, int $kosId, KosPhotoService $photos): JsonResponse
    {
        $input = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $photo = $photos->uploadForApplicant($kosId, $this->user($request), $input['photo']);

        return response()->json(['data' => $photo], 201);
    }

    public function delete(Request $request, int $kosId, int $photoId, KosPhotoService $photos): Response
    {
        $photos->delete($kosId, $photoId, $this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
