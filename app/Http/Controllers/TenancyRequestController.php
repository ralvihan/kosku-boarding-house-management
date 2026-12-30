<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationService;
use App\Services\TenancyRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TenancyRequestController extends Controller
{
    public function page(Request $request, int $kosId, TenancyRequestService $requests): InertiaResponse
    {
        $user = $this->user($request);

        return Inertia::render('TenantRequests', [
            'kosId' => $kosId,
            'requests' => $requests->requests($kosId, $user, 'pending'),
            'role' => DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->value('role'),
        ]);
    }

    public function index(Request $request, int $kosId, TenancyRequestService $requests): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected']]);

        return response()->json(['data' => $requests->requests(
            $kosId,
            $this->user($request),
            $input['status'] ?? null,
        )]);
    }

    public function myRequests(Request $request, int $kosId, TenancyRequestService $requests): JsonResponse
    {
        return response()->json(['data' => $requests->myRequests($kosId, $this->user($request))]);
    }

    public function roomOptions(Request $request, int $kosId, TenancyRequestService $requests): JsonResponse
    {
        return response()->json(['data' => $requests->roomOptions($kosId, $this->user($request))]);
    }

    public function create(
        Request $request,
        int $kosId,
        TenancyRequestService $requests,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'type' => ['required', 'in:renew,checkout,move'],
            'room_id' => ['nullable', 'integer', 'required_if:type,move'],
            'months' => ['nullable', 'integer', 'min:1', 'max:24'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $id = $requests->create(
            $kosId,
            $this->user($request),
            (string) $input['type'],
            isset($input['months']) ? (int) $input['months'] : null,
            isset($input['end_date']) ? (string) $input['end_date'] : null,
            $notifications,
            isset($input['room_id']) ? (int) $input['room_id'] : null,
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function decide(
        Request $request,
        int $kosId,
        int $requestId,
        TenancyRequestService $requests,
    ): SymfonyResponse {
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'proposed_price' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
            'override' => ['nullable', 'boolean'],
            'room_id' => ['nullable', 'integer'],
        ]);
        $requests->decide(
            $kosId,
            $requestId,
            $this->user($request),
            (bool) $input['approve'],
            isset($input['proposed_price']) ? (int) $input['proposed_price'] : null,
            isset($input['note']) ? (string) $input['note'] : null,
            (bool) ($input['override'] ?? false),
            isset($input['room_id']) ? (int) $input['room_id'] : null,
        );

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
