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
            'kosList' => $kos->platformKosList($admin),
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

        $pending = fn (string $table): int => \Illuminate\Support\Facades\DB::table($table)->where('status', 'pending')->count();

        return response()->json(['data' => [
            'count' => $kos->pendingAdminActionCount($admin),
            'kos' => $pending('kos_registration_requests'),
            'promosi' => $pending('kos_promotions'),
            'banding' => $kos->openAppealCount(),
            'nonaktif' => $kos->deactivationCount(),
        ]]);
    }

    public function decideKosRegistration(Request $request, int $requestId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $admin = $this->user($request);
        $this->authorizePlatformAdmin($admin);
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['required_if:approve,false', 'nullable', 'string', 'max:255'],
        ], ['note.required_if' => 'Alasan penolakan wajib diisi.']);

        $kos->decideRegistration(
            $admin,
            $requestId,
            (bool) $input['approve'],
            $input['note'] ?? null,
        );

        return response()->noContent();
    }

    public function adminDashboard(Request $request, KosRegistrationService $kos): Response
    {
        $this->authorizePlatformAdmin($this->user($request));

        // Kos per status menurut bulan daftar, 12 bulan terakhir.
        $rows = \Illuminate\Support\Facades\DB::table('kos')
            ->where('created_at', '>=', now()->startOfMonth()->subMonthsNoOverflow(11))
            ->get(['status', 'created_at']);
        $trend = collect(range(11, 0))->map(static function (int $mundur) use ($rows): array {
            $bulan = now()->startOfMonth()->subMonthsNoOverflow($mundur);
            $isi = $rows->filter(static fn ($row): bool => str_starts_with((string) $row->created_at, $bulan->format('Y-m')))->countBy('status');

            return ['period' => $bulan->format('Y-m'), 'status' => $isi->all()];
        });

        return Inertia::render('AdminDashboard', ['overview' => $kos->platformOverview(), 'trend' => $trend, 'acara' => \Illuminate\Support\Facades\DB::table('calendar_events')->where('user_id', $admin->id ?? auth()->id())->pluck('date')]);
    }

    public function adminKosDetail(Request $request, int $kosId, KosRegistrationService $kos): Response
    {
        $this->authorizePlatformAdmin($this->user($request));

        return Inertia::render('AdminKosDetail', ['kos' => $kos->platformKosDetail($kosId)]);
    }

    public function setKosStatus(Request $request, int $kosId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $this->authorizePlatformAdmin($this->user($request));
        $input = $request->validate([
            'status' => ['required', 'in:verified,suspended,inactive'],
            'note' => ['required_unless:status,verified', 'nullable', 'string', 'max:255'],
        ], ['note.required_unless' => 'Alasan wajib diisi.']);
        $kos->setKosStatus($kosId, $input['status'], $input['note'] ?? null);

        return response()->noContent();
    }

    public function requestDeactivation(Request $request, int $kosId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $input = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Alasan wajib diisi.']);
        $kos->requestDeactivation($kosId, $this->user($request), $input['reason']);

        return response()->noContent();
    }

    public function cancelDeactivation(Request $request, int $kosId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $kos->cancelDeactivation($kosId, $this->user($request));

        return response()->noContent();
    }

    public function decideDeactivation(Request $request, int $kosId, KosRegistrationService $kos): \Illuminate\Http\Response
    {
        $this->authorizePlatformAdmin($this->user($request));
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['required_if:approve,false', 'nullable', 'string', 'max:255'],
        ], ['note.required_if' => 'Alasan penolakan wajib diisi.']);
        $kos->decideDeactivation($kosId, (bool) $input['approve']);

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
            'district' => ['required', 'string', 'max:100'],
            'village' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'digits:5'],
            'gender_type' => ['required', 'in:putra,putri,campur'],
            'rental_periods' => ['required', 'array', 'min:1'],
            'rental_periods.*' => ['distinct', 'in:daily,weekly,monthly,yearly'],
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
