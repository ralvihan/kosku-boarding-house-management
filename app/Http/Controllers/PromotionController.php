<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationService;
use App\Services\PromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PromotionController extends Controller
{
    public function ownerPage(Request $request, int $kosId, PromotionService $promotions): InertiaResponse
    {
        return Inertia::render('KosPromotion', [
            'kosId' => $kosId,
            'overview' => $promotions->overview($kosId, $this->user($request)),
        ]);
    }

    public function ownerOverview(Request $request, int $kosId, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->overview($kosId, $this->user($request))]);
    }

    public function submit(
        Request $request,
        int $kosId,
        PromotionService $promotions,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $promotionId = $promotions->submit(
            $kosId,
            $this->user($request),
            $input['proof'],
            $notifications,
        );

        return response()->json(['data' => ['id' => $promotionId]], 201);
    }

    public function adminPage(Request $request, PromotionService $promotions): InertiaResponse
    {
        return Inertia::render('AdminPromotions', $promotions->adminOverview($this->user($request)));
    }

    public function adminList(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->promotions($this->user($request))]);
    }

    public function adminMetrics(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->analyticsForAdmin($this->user($request))]);
    }

    public function adminSettings(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->settingsForAdmin($this->user($request))]);
    }

    public function updateAdminSettings(Request $request, PromotionService $promotions): Response
    {
        $input = $request->validate([
            'payment_instructions' => ['required', 'string', 'max:2000'],
        ]);
        $promotions->updatePaymentInstructions(
            $this->user($request),
            (string) $input['payment_instructions'],
        );

        return response()->noContent();
    }

    public function decide(
        Request $request,
        int $promotionId,
        PromotionService $promotions,
        NotificationService $notifications,
    ): Response {
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $promotions->decide(
            $promotionId,
            $this->user($request),
            (bool) $input['approve'],
            isset($input['note']) ? (string) $input['note'] : null,
            $notifications,
        );

        return response()->noContent();
    }

    public function proof(Request $request, int $promotionId, PromotionService $promotions): SymfonyResponse
    {
        $path = $promotions->proofPath($promotionId, $this->user($request));
        $disk = Storage::disk('local');
        $response = response()->file($disk->path($path), [
            'Content-Type' => strtolower((string) $disk->mimeType($path)),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
