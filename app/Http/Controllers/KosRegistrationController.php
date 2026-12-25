<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\KosRegistrationService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KosRegistrationController extends Controller
{
    public function adminPage(Request $request, KosRegistrationService $kos): Response
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);

        return Inertia::render('AdminKosRequests', [
            'requests' => $kos->pendingRequests(),
        ]);
    }

    public function adminRequests(Request $request, KosRegistrationService $kos): JsonResponse
    {
        $this->authorizePlatformAdmin($this->user($request));

        return response()->json(['data' => $kos->pendingRequests()]);
    }

    public function adminKosPage(Request $request, KosRegistrationService $kos): Response
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);

        return Inertia::render('AdminKosList', [
            'kosList' => $kos->platformKosList($admin),
        ]);
    }

    public function adminKosList(Request $request, KosRegistrationService $kos): JsonResponse
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);

        return response()->json(['data' => $kos->platformKosList($admin)]);
    }

    public function adminPendingCount(Request $request, KosRegistrationService $kos): JsonResponse
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);

        return response()->json(['data' => ['count' => $kos->pendingAdminActionCount($admin)]]);
    }

    public function decideKosRegistration(Request $request, int $requestId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $kos->decideRegistration(
            $admin,
            $requestId,
            (bool) $input['approve'],
            $input['note'] ?? null,
        );

        return response()->noContent();
    }

    public function create(
        Request $request,
        KosRegistrationService $kos,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'gender_type' => ['nullable', 'in:putra,putri,campur'],
            'rules' => ['nullable', 'string', 'max:10000'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'facilities' => ['nullable', 'array', 'max:30'],
            'facilities.*' => ['nullable', 'string', 'max:50'],
        ]);
        $facilities = array_map(
            static fn (?string $facility): string => $facility ?? '',
            $input['facilities'] ?? [],
        );
        unset($input['facilities']);
        $input['latitude'] = isset($input['latitude']) ? (float) $input['latitude'] : null;
        $input['longitude'] = isset($input['longitude']) ? (float) $input['longitude'] : null;
        $id = $kos->createKos($this->user($request), $input, $facilities, $notifications);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function createInvite(Request $request, int $kosId, KosRegistrationService $kos): JsonResponse
    {
        $code = $kos->createManagerInvite($kosId, $this->user($request));

        return response()->json(['data' => ['code' => $code]], 201);
    }

    public function acceptInvite(Request $request, KosRegistrationService $kos): JsonResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $id = $kos->acceptInvite($this->user($request), $input['code']);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function authorizePlatformAdmin(User $user): void
    {
        abort_unless($user->is_super_admin, 403, 'Akses khusus admin platform.');
    }
}
