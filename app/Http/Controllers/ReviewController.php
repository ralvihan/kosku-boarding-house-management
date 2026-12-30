<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReviewController extends Controller
{
    public function page(Request $request, int $kosId): InertiaResponse
    {
        $kos = DB::table('kos_members as m')->join('kos as k', 'k.id', '=', 'm.kos_id')
            ->where('m.user_id', $this->user($request)->id)->where('k.id', $kosId)
            ->first(['k.id', 'k.slug', 'k.name']);
        abort_if($kos === null, 403, 'Kamu bukan anggota kos ini.');

        return Inertia::render('KosUlasan', [
            'slug' => $kos->slug,
            'kos' => ['id' => (int) $kos->id, 'name' => $kos->name],
        ]);
    }

    public function index(Request $request, string $slug, ReviewService $reviews): JsonResponse
    {
        $filters = $request->validate([
            'rating' => ['nullable', 'integer', 'between:0,5'],
            'before_id' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'data' => $reviews->publicList(
                $slug,
                $request->user(),
                (int) ($filters['rating'] ?? 0),
                (int) ($filters['before_id'] ?? 0),
            ),
        ]);
    }

    public function create(Request $request, int $kosId, ReviewService $reviews): JsonResponse
    {
        $input = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'author_hidden' => ['sometimes', 'boolean'],
            'avatar_hidden' => ['sometimes', 'boolean'],
        ]);

        $id = $reviews->create(
            $kosId,
            $this->user($request),
            (int) $input['rating'],
            $input['comment'] ?? null,
            (bool) ($input['author_hidden'] ?? false),
            (bool) ($input['avatar_hidden'] ?? false),
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function setNameVisibility(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $input = $request->validate(['hidden' => ['required', 'boolean']]);
        $reviews->setAuthorHidden($kosId, $reviewId, $this->user($request), (bool) $input['hidden']);

        return response()->noContent();
    }

    public function setAvatarVisibility(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $input = $request->validate(['hidden' => ['required', 'boolean']]);
        $reviews->setAvatarHidden($kosId, $reviewId, $this->user($request), (bool) $input['hidden']);

        return response()->noContent();
    }

    public function delete(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $reviews->deleteOwnReview($kosId, $reviewId, $this->user($request));

        return response()->noContent();
    }

    public function like(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $reviews->like($kosId, $reviewId, $this->user($request));

        return response()->noContent();
    }

    public function unlike(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $reviews->unlike($kosId, $reviewId, $this->user($request));

        return response()->noContent();
    }

    public function reply(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $input = $request->validate(['reply' => ['required', 'string', 'max:2000']]);
        $reviews->reply($kosId, $reviewId, $this->user($request), $input['reply']);

        return response()->noContent();
    }

    public function deleteReply(Request $request, int $kosId, int $reviewId, ReviewService $reviews): Response
    {
        $reviews->deleteReply($kosId, $reviewId, $this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
