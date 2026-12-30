<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $id = $request->user()->id;

        return Inertia::render('calendar/Index', [
            'events' => DB::table('calendar_events')->where('user_id', $id)->orderBy('date')->orderBy('time')->get(),
            // Jatuh tempo milik penghuni itu sendiri.
            'dues' => DB::table('invoices as i')->join('tenancies as t', 't.id', '=', 'i.tenancy_id')
                ->where('t.user_id', $id)->whereIn('i.status', ['unpaid', 'partial', 'pending_verification'])
                ->selectRaw('COALESCE(i.promised_date, i.due_date) as date')->pluck('date'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('calendar/Form', ['event' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        DB::table('calendar_events')->insert($this->data($request) + ['user_id' => $request->user()->id]);

        return redirect('/calendar');
    }

    public function show(Request $request, int $id): Response
    {
        return Inertia::render('calendar/Show', ['event' => $this->own($request, $id)]);
    }

    public function edit(Request $request, int $id): Response
    {
        return Inertia::render('calendar/Form', ['event' => $this->own($request, $id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->own($request, $id);
        DB::table('calendar_events')->where('id', $id)->update($this->data($request));

        return redirect("/calendar/{$id}");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->own($request, $id);
        DB::table('calendar_events')->where('id', $id)->delete();

        return redirect('/calendar');
    }

    // Acara bersifat pribadi: milik orang lain dianggap tidak ada.
    private function own(Request $request, int $id): object
    {
        return DB::table('calendar_events')->where('user_id', $request->user()->id)->where('id', $id)->first() ?? abort(404);
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
