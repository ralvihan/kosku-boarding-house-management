<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class NotificationController extends Controller
{
    public function page(): InertiaResponse
    {
        return Inertia::render('Notifications');
    }

    public function index(Request $request, NotificationService $notifications): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'before_created_at' => ['nullable', 'date_format:Y-m-d H:i:s', 'required_with:before_id'],
            'before_id' => ['nullable', 'integer', 'min:1', 'required_with:before_created_at'],
        ]);

        return response()->json(['data' => $notifications->list(
            $this->user($request),
            isset($input['limit']) ? (int) $input['limit'] : 30,
            isset($input['before_created_at']) ? (string) $input['before_created_at'] : null,
            isset($input['before_id']) ? (int) $input['before_id'] : null,
        )]);
    }

    public function unread(Request $request, NotificationService $notifications): JsonResponse
    {
        return response()->json([
            'data' => ['unread' => $notifications->unreadCount($this->user($request))],
        ]);
    }

    public function read(Request $request, int $notificationId, NotificationService $notifications): Response
    {
        $notifications->markRead($this->user($request), $notificationId);

        return response()->noContent();
    }

    public function readAll(Request $request, NotificationService $notifications): Response
    {
        $notifications->markAllRead($this->user($request));

        return response()->noContent();
    }

    public function readKos(
        Request $request,
        int $kosId,
        NotificationService $notifications,
    ): Response {
        $input = $request->validate([
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['required', 'string', 'in:chat,announcement,payment,request,adjustment'],
        ]);
        $notifications->markKosRead($kosId, $this->user($request), $input['types']);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
