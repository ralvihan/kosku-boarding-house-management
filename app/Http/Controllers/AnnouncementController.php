<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AnnouncementController extends Controller
{
    public function page(Request $request, int $kosId, AnnouncementService $announcements): InertiaResponse
    {
        $user = $this->user($request);

        return Inertia::render('Announcements', [
            'kosId' => $kosId,
            'announcements' => $announcements->list($kosId, $user),
            'role' => DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->value('role'),
        ]);
    }

    public function index(Request $request, int $kosId, AnnouncementService $announcements): JsonResponse
    {
        return response()->json(['data' => $announcements->list($kosId, $this->user($request))]);
    }

    public function create(
        Request $request,
        int $kosId,
        AnnouncementService $announcements,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $id = $announcements->create(
            $kosId,
            $this->user($request),
            (string) $input['title'],
            (string) $input['body'],
            $notifications,
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function update(
        Request $request,
        int $kosId,
        int $announcementId,
        AnnouncementService $announcements,
    ): Response {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $announcements->update(
            $kosId,
            $announcementId,
            $this->user($request),
            (string) $input['title'],
            (string) $input['body'],
        );

        return response()->noContent();
    }

    public function delete(
        Request $request,
        int $kosId,
        int $announcementId,
        AnnouncementService $announcements,
    ): Response {
        $announcements->delete($kosId, $announcementId, $this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
