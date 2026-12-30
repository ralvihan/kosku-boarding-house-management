<?php

namespace App\Http\Controllers;

use App\Services\ResidentInviteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResidentInviteController extends Controller
{
    public function __construct(private ResidentInviteService $invites) {}

    public function index(Request $request, int $kosId): JsonResponse
    {
        return response()->json(['data' => $this->invites->list($kosId, $request->user())]);
    }

    public function create(Request $request, int $kosId): JsonResponse
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:255'], 'room_id' => ['nullable', 'integer']]);
        $token = $this->invites->create($kosId, $request->user(), $input['email'], isset($input['room_id']) ? (int) $input['room_id'] : null);

        return response()->json(['data' => ['url' => url('/invite/'.$token)]], 201);
    }

    public function show(Request $request, string $token): Response
    {
        return Inertia::render('Undangan', ['token' => $token, 'invite' => $this->invites->show($token, $request->user())]);
    }

    public function submit(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'billing_cycle' => ['required', 'in:daily,weekly,monthly,yearly'],
            'lease_type' => ['required', 'in:monthly,fixed'],
            'months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'phone' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->invites->submit($token, $request->user(), $data);

        return response()->json(['data' => true]);
    }

    public function decide(Request $request, int $kosId, int $inviteId): JsonResponse
    {
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'due_day' => ['required', 'integer', 'between:1,28'],
            'deposit_amount' => ['required', 'integer', 'min:0'],
        ]);
        $this->invites->decide($kosId, $inviteId, $request->user(), (bool) $input['approve'], (int) $input['due_day'], (int) $input['deposit_amount']);

        return response()->json(['data' => true]);
    }

    public function cancel(Request $request, int $kosId, int $inviteId): JsonResponse
    {
        $this->invites->cancel($kosId, $inviteId, $request->user());

        return response()->json(['data' => true]);
    }
}
