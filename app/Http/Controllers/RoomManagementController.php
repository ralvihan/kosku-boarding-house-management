<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RoomManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RoomManagementController extends Controller
{
    public function page(Request $request, int $kosId, RoomManagementService $rooms): InertiaResponse
    {
        $user = $this->user($request);
        $role = $rooms->authorize($kosId, $user, ['owner', 'manager']);
        $kos = DB::table('kos')->where('id', $kosId)->first(['id', 'name']);
        abort_if($kos === null, 404, 'Kos tidak ditemukan.');

        return Inertia::render('Rooms', [
            'kosId' => $kosId,
            'kosName' => $kos->name,
            'role' => $role,
            'roomTypes' => $rooms->roomTypes($kosId, $user),
            'rooms' => $rooms->rooms($kosId, $user),
        ]);
    }

    public function roomTypes(Request $request, int $kosId, RoomManagementService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->roomTypes($kosId, $this->user($request))]);
    }

    public function createRoomType(Request $request, int $kosId, RoomManagementService $rooms): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price_monthly' => ['required', 'integer', 'min:1'],
            'size_m2' => ['nullable', 'numeric', 'between:0,999.9'],
            'price_daily' => ['nullable', 'integer', 'min:1'],
            'price_weekly' => ['nullable', 'integer', 'min:1'],
            'price_yearly' => ['nullable', 'integer', 'min:1'],
        ]);
        $input = [
            'name' => $input['name'],
            'price_monthly' => (int) $input['price_monthly'],
            'size_m2' => isset($input['size_m2']) ? (float) $input['size_m2'] : null,
            'price_daily' => $input['price_daily'] ?? null,
            'price_weekly' => $input['price_weekly'] ?? null,
            'price_yearly' => $input['price_yearly'] ?? null,
        ];
        $id = $rooms->createRoomType($kosId, $this->user($request), $input);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function updateRoomType(Request $request, int $kosId, int $typeId, RoomManagementService $rooms): Response
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price_monthly' => ['required', 'integer', 'min:1'],
            'size_m2' => ['nullable', 'numeric', 'between:0,999.9'],
            'price_daily' => ['nullable', 'integer', 'min:1'],
            'price_weekly' => ['nullable', 'integer', 'min:1'],
            'price_yearly' => ['nullable', 'integer', 'min:1'],
        ]);
        $input = [
            'name' => $input['name'],
            'price_monthly' => (int) $input['price_monthly'],
            'size_m2' => isset($input['size_m2']) ? (float) $input['size_m2'] : null,
            'price_daily' => $input['price_daily'] ?? null,
            'price_weekly' => $input['price_weekly'] ?? null,
            'price_yearly' => $input['price_yearly'] ?? null,
        ];
        $rooms->updateRoomType($kosId, $typeId, $this->user($request), $input);

        return response()->noContent();
    }

    public function deleteRoomType(Request $request, int $kosId, int $typeId, RoomManagementService $rooms): Response
    {
        $rooms->deleteRoomType($kosId, $typeId, $this->user($request));

        return response()->noContent();
    }

    public function rooms(Request $request, int $kosId, RoomManagementService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->rooms($kosId, $this->user($request))]);
    }

    public function createRoom(Request $request, int $kosId, RoomManagementService $rooms): JsonResponse
    {
        $input = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
            'number' => ['required', 'string', 'max:20'],
            'floor' => ['nullable', 'integer', 'between:-128,127'],
        ]);
        $input = [
            'room_type_id' => (int) $input['room_type_id'],
            'number' => $input['number'],
            'floor' => isset($input['floor']) ? (int) $input['floor'] : null,
        ];
        $id = $rooms->createRoom($kosId, $this->user($request), $input);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function setRoomStatus(Request $request, int $kosId, int $roomId, RoomManagementService $rooms): Response
    {
        $input = $request->validate(['status' => ['required', 'in:available,maintenance']]);
        $rooms->setRoomStatus($kosId, $roomId, $this->user($request), $input['status']);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
