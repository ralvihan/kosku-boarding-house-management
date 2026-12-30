<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BillingService;
use App\Services\RoomManagementService;
use App\Services\TenancyRequestService;
use App\Services\TenancyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TenancyController extends Controller
{
    public function page(
        Request $request,
        int $kosId,
        TenancyService $tenancies,
        RoomManagementService $rooms,
    ): InertiaResponse {
        $user = $this->user($request);

        // Satu halaman untuk semua peran; penghuni hanya menerima data direktori.
        $role = DB::table('kos_members')
            ->where('kos_id', $kosId)
            ->where('user_id', $user->id)
            ->value('role');
        if ($role === 'resident') {
            return Inertia::render('Residents', [
                'kosId' => $kosId,
                'residents' => $tenancies->residents($kosId, $user),
            ]);
        }

        return Inertia::render('Tenancies', [
            'kosId' => $kosId,
            'tenancies' => $tenancies->list($kosId, $user),
            'rooms' => $rooms->rooms($kosId, $user),
        ]);
    }

    public function residentsPage(int $kosId): RedirectResponse
    {
        $slug = DB::table('kos')->where('id', $kosId)->value('slug');

        return redirect('/kos/'.($slug ?: $kosId).'/tenancies');
    }

    public function myTenancyPage(
        Request $request,
        int $kosId,
        TenancyService $tenancies,
        BillingService $billing,
        TenancyRequestService $requests,
    ): InertiaResponse {
        $user = $this->user($request);

        return Inertia::render('MyTenancy', [
            'kosId' => $kosId,
            'tenancies' => $tenancies->myTenancy($kosId, $user),
            'invoices' => $billing->invoices($kosId, $user),
            'payments' => $billing->myPayments($kosId, $user),
            'requests' => $requests->myRequests($kosId, $user),
            'roomType' => DB::table('tenancies as t')
                ->join('rooms as r', 'r.id', '=', 't.room_id')
                ->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
                ->where('t.kos_id', $kosId)
                ->where('t.user_id', $user->id)
                ->where('t.status', 'active')
                ->value('rt.name'),
        ]);
    }

    public function index(Request $request, int $kosId, TenancyService $tenancies): JsonResponse
    {
        $status = $request->query('status');
        if ($status !== null && $status !== '') {
            $input = $request->validate(['status' => ['required', 'in:active,pending,ended']]);
            $status = $input['status'];
        } else {
            $status = null;
        }

        return response()->json(['data' => $tenancies->list($kosId, $this->user($request), $status)]);
    }

    public function create(Request $request, int $kosId, TenancyService $tenancies): JsonResponse
    {
        $input = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
            'resident_email' => ['required', 'email', 'max:255'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'lease_type' => ['required', 'in:monthly,fixed'],
            'billing_cycle' => ['sometimes', 'in:daily,weekly,monthly,yearly'],
            'months' => ['required', 'integer', 'min:0', 'max:60'],
            'due_day' => ['required', 'integer', 'between:1,28'],
            'monthly_price' => ['nullable', 'integer', 'min:1'],
            'deposit_amount' => ['required', 'integer', 'min:0'],
        ]);
        $id = $tenancies->create(
            $kosId,
            $this->user($request),
            (int) $input['room_id'],
            (string) $input['resident_email'],
            (string) $input['start_date'],
            (string) $input['lease_type'],
            (int) $input['months'],
            (int) $input['due_day'],
            isset($input['monthly_price']) ? (int) $input['monthly_price'] : null,
            (int) $input['deposit_amount'],
            (string) ($input['billing_cycle'] ?? 'monthly'),
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function end(Request $request, int $kosId, int $tenancyId, TenancyService $tenancies): JsonResponse
    {
        $input = $request->validate([
            'deposit_status' => ['nullable', 'in:refunded,forfeited'],
        ]);
        $result = $tenancies->end(
            $kosId,
            $tenancyId,
            $this->user($request),
            $input['deposit_status'] ?? null,
        );

        return response()->json(['data' => $result]);
    }

    public function revokeAccess(Request $request, int $kosId, int $tenancyId, TenancyService $tenancies): Response
    {
        $tenancies->revokeAccess($kosId, $tenancyId, $this->user($request));

        return response()->noContent();
    }

    public function myTenancy(Request $request, int $kosId, TenancyService $tenancies): JsonResponse
    {
        return response()->json(['data' => $tenancies->myTenancy($kosId, $this->user($request))]);
    }

    public function setDirectoryVisibility(Request $request, int $kosId, TenancyService $tenancies): Response
    {
        $input = $request->validate(['hidden' => ['required', 'boolean']]);
        $tenancies->setDirectoryVisibility($kosId, $this->user($request), (bool) $input['hidden']);

        return response()->noContent();
    }

    public function residents(Request $request, int $kosId, TenancyService $tenancies): JsonResponse
    {
        return response()->json(['data' => $tenancies->residents($kosId, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
