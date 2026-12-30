<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $kosId = $request->integer('kos');
        abort_if($kosId < 1, 422, 'Parameter kos wajib diisi.');
        $days = $request->integer('days') === 30 ? 30 : 7;
        $role = DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $user->id)->value('role');
        abort_unless($user->is_super_admin || in_array($role, ['owner', 'manager'], true), 403);

        $scope = fn (string $table) => DB::table($table)->where('kos_id', $kosId);
        $start = now()->subDays($days - 1)->startOfDay();
        $payments = $scope('payments')->where('status', 'confirmed')
            ->where('confirmed_at', '>=', $start)
            ->get(['amount', 'confirmed_at']);
        $byDay = $payments->groupBy(fn ($row) => substr($row->confirmed_at, 0, 10));
        $series = collect(range(0, $days - 1))->map(function (int $offset) use ($start, $byDay): array {
            $day = $start->copy()->addDays($offset);
            $rows = $byDay->get($day->toDateString(), collect());

            return ['label' => $day->format('d/m'), 'income' => (int) $rows->sum('amount'), 'count' => $rows->count()];
        });

        return response()->json(['data' => [
            'series' => $series,
            'events' => $scope('invoices')->whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now()->subMonths(2)->toDateString(), Carbon::now()->addMonths(3)->toDateString()])
                ->distinct()->pluck('due_date')->map(fn ($date) => substr($date, 0, 10))->values(),
        ]]);
    }
}
