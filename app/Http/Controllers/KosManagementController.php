<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\KosManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class KosManagementController extends Controller
{
    public function page(Request $request, int $kosId, KosManagementService $kos): InertiaResponse
    {
        $result = $kos->get($kosId, $this->user($request));
        abort_unless($result['role'] === 'owner', 403, 'Hanya pemilik kos yang dapat mengubah data kos.');

        return Inertia::render('KosSettings', [
            'kos' => $result['kos'],
            'role' => $result['role'],
        ]);
    }

    public function membersPage(Request $request, int $kosId, KosManagementService $kos): InertiaResponse
    {
        return Inertia::render('KosMembers', [
            'kosId' => $kosId,
            'members' => $kos->members($kosId, $this->user($request)),
        ]);
    }

    public function get(Request $request, int $kosId, KosManagementService $kos): JsonResponse
    {
        return response()->json(['data' => $kos->get($kosId, $this->user($request))]);
    }

    public function update(Request $request, int $kosId, KosManagementService $kos): Response
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:20000'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'village' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'digits:5'],
            'rental_periods' => ['required', 'array', 'min:1'],
            'rental_periods.*' => ['distinct', 'in:daily,weekly,monthly,yearly'],
            'gender_type' => ['required', 'in:putra,putri,campur'],
            'rules' => ['nullable', 'string', 'max:20000'],
            'facilities' => ['nullable', 'array', 'max:40'],
            'facilities.*' => ['required', 'string', 'max:80'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'latitude' => ['present', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['present', 'nullable', 'numeric', 'between:-180,180'],
        ]);
        $kos->update(
            $kosId,
            $this->user($request),
            $input,
            $input['facilities'] ?? [],
        );

        return response()->noContent();
    }

    public function summary(Request $request, int $kosId, KosManagementService $kos): JsonResponse
    {
        return response()->json(['data' => $kos->summary($kosId, $this->user($request))]);
    }

    public function members(Request $request, int $kosId, KosManagementService $kos): JsonResponse
    {
        return response()->json(['data' => $kos->members($kosId, $this->user($request))]);
    }

    public function removeManager(
        Request $request,
        int $kosId,
        int $userId,
        KosManagementService $kos,
    ): Response {
        $kos->removeManager($kosId, $userId, $this->user($request));

        return response()->noContent();
    }

    public function dashboardPage(Request $request, int $kosId, KosManagementService $kos): InertiaResponse
    {
        $user = $this->user($request);
        $management = $kos->get($kosId, $user);

        return Inertia::render('KosOverview', [
            'kos' => $management['kos'],
            'role' => $management['role'],
            'summary' => $kos->summary($kosId, $user),
            'ratings' => \Illuminate\Support\Facades\DB::table('reviews')
                ->where('kos_id', $kosId)
                ->where('is_visible', true)
                ->select('rating')
                ->selectRaw('COUNT(*) AS total')
                ->groupBy('rating')
                ->pluck('total', 'rating'),
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
