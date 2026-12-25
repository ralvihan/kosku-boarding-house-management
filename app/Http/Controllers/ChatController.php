<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ChatController extends Controller
{
    public function page(Request $request, int $kosId, ChatService $chat): InertiaResponse
    {
        $user = $this->user($request);
        $chat->assertCanChat($kosId, $user);

        return Inertia::render('Chat', [
            'kosId' => $kosId,
            'kosName' => (string) DB::table('kos')->where('id', $kosId)->value('name'),
            'userId' => (int) $user->id,
            'messages' => $chat->list($kosId, $user),
        ]);
    }

    public function index(Request $request, int $kosId, ChatService $chat): JsonResponse
    {
        $input = $request->validate([
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'before_id' => ['nullable', 'integer', 'min:1'],
            'after_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $chat->list(
            $kosId,
            $this->user($request),
            isset($input['limit']) ? (int) $input['limit'] : 50,
            isset($input['before_id']) ? (int) $input['before_id'] : null,
            isset($input['after_id']) ? (int) $input['after_id'] : null,
        )]);
    }

    public function post(Request $request, int $kosId, ChatService $chat): JsonResponse
    {
        $input = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        return response()->json([
            'data' => $chat->post($kosId, $this->user($request), (string) $input['body']),
        ], 201);
    }

    public function markRead(Request $request, int $kosId, ChatService $chat): Response
    {
        $chat->markRead($kosId, $this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
