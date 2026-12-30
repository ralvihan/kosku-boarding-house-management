<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Aduan hanya bisa dilihat pelapor serta pemilik/pengelola kos tersebut. */
class ReportController extends Controller
{
    public function index(Request $request, int $kosId): InertiaResponse
    {
        $role = $this->role($request, $kosId);

        return Inertia::render('Reports', [
            'kosId' => $kosId,
            'role' => $role,
            'reports' => $this->query($request, $kosId, $role)->orderByDesc('r.id')->get()->map(function (object $r): object {
                $r->avatar_url = $r->avatar_file ? '/api/public/avatars/'.$r->avatar_file : '';

                return $r;
            }),
        ]);
    }

    public function form(Request $request, int $kosId): InertiaResponse
    {
        abort_unless($this->role($request, $kosId) === 'resident', 403, 'Hanya penghuni yang bisa membuat aduan.');

        return Inertia::render('ReportForm', ['kosId' => $kosId]);
    }

    public function show(Request $request, int $kosId): InertiaResponse
    {
        $role = $this->role($request, $kosId);
        $id = (int) $request->route('reportId');
        $report = $this->query($request, $kosId, $role)->where('r.id', $id)->first();
        abort_if($report === null, 404, 'Aduan tidak ditemukan.');

        return Inertia::render('ReportDetail', [
            'kosId' => $kosId,
            'role' => $role,
            'report' => $report,
            'files' => DB::table('kos_report_files')->where('report_id', $id)->get(['id', 'mime']),
            'replies' => DB::table('kos_report_replies as p')
                ->join('users as u', 'u.id', '=', 'p.user_id')
                ->where('p.report_id', $id)
                ->orderBy('p.id')
                ->get(['p.id', 'p.body', 'p.created_at', 'u.name', DB::raw('p.user_id = '.(int) $report->reporter_id.' as dari_pengadu')]),
            'isReporter' => (int) $report->reporter_id === (int) $request->user()->id,
        ]);
    }

    public function store(Request $request, int $kosId, NotificationService $notifications): JsonResponse
    {
        abort_unless($this->role($request, $kosId) === 'resident', 403, 'Hanya penghuni yang bisa membuat aduan.');
        $input = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime', 'max:20480'],
        ], [
            'files.max' => 'Maksimal 5 berkas.',
            'files.*.mimetypes' => 'Berkas harus foto (JPG, PNG, WEBP) atau video (MP4, WEBM, MOV).',
            'files.*.max' => 'Ukuran tiap berkas maksimal 20 MB.',
            'files.*.uploaded' => 'Berkas gagal diunggah. Ukurannya mungkin terlalu besar.',
        ]);
        $user = $request->user();

        $id = DB::transaction(function () use ($request, $input, $kosId, $user, $notifications): int {
            $id = (int) DB::table('kos_reports')->insertGetId([
                'kos_id' => $kosId,
                'reporter_id' => $user->id,
                'title' => $input['title'],
                'body' => $input['body'],
                'created_at' => now(),
            ]);
            foreach ($request->file('files', []) as $file) {
                DB::table('kos_report_files')->insert([
                    'report_id' => $id,
                    'file_name' => basename((string) $file->store('reports', 'local')),
                    'mime' => (string) $file->getMimeType(),
                ]);
            }
            $notifications->notifyKosStaff($kosId, $user->id, 'request', 'Aduan baru', "{$user->name} mengirim aduan: {$input['title']}", "/kos/{$kosId}/reports/{$id}");

            return $id;
        });

        return response()->json(['data' => ['id' => $id]], 201);
    }

    /** Balasan dari pengadu atau pengelola. Status berubah sendiri. */
    public function reply(Request $request, int $kosId, NotificationService $notifications): JsonResponse
    {
        $input = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $user = $request->user();
        $report = $this->find($request, $kosId);
        $pengadu = (int) $report->reporter_id === (int) $user->id;
        abort_if($report->status === 'selesai', 422, 'Aduan sudah selesai, tidak bisa dibalas lagi.');

        DB::transaction(function () use ($report, $user, $input, $pengadu, $kosId, $notifications): void {
            DB::table('kos_report_replies')->insert([
                'report_id' => $report->id,
                'user_id' => $user->id,
                'body' => $input['body'],
                'created_at' => now(),
            ]);
            // Status jadi diproses begitu pengelola membalas.
            $status = $pengadu && $report->status === 'baru' ? 'baru' : 'diproses';
            DB::table('kos_reports')->where('id', $report->id)->update(['status' => $status, 'updated_at' => now()]);

            $link = "/kos/{$kosId}/reports/{$report->id}";
            $isi = "{$user->name} membalas aduan: {$report->title}";
            if ($pengadu) {
                $notifications->notifyKosStaff($kosId, $user->id, 'request', 'Balasan aduan', $isi, $link);
            } else {
                $notifications->notifyUser((int) $report->reporter_id, $kosId, 'request', 'Balasan aduan', $isi, $link);
            }
        });

        return response()->json(['data' => null], 201);
    }

    /** Pengadu atau pengelola menyelesaikan aduan. */
    public function done(Request $request, int $kosId, NotificationService $notifications): JsonResponse
    {
        $user = $request->user();
        $report = $this->find($request, $kosId);
        abort_if($report->status === 'selesai', 422, 'Aduan sudah selesai.');

        DB::table('kos_reports')->where('id', $report->id)->update(['status' => 'selesai', 'updated_at' => now()]);
        $isi = "{$user->name} menyelesaikan aduan: {$report->title}";
        $link = "/kos/{$kosId}/reports/{$report->id}";
        if ((int) $report->reporter_id === (int) $user->id) {
            $notifications->notifyKosStaff($kosId, $user->id, 'request', 'Aduan selesai', $isi, $link);
        } else {
            $notifications->notifyUser((int) $report->reporter_id, $kosId, 'request', 'Aduan selesai', $isi, $link);
        }

        return response()->json(['data' => null]);
    }

    private function find(Request $request, int $kosId): object
    {
        $role = $this->role($request, $kosId);
        $report = $this->query($request, $kosId, $role)->where('r.id', (int) $request->route('reportId'))->first();
        abort_if($report === null, 404, 'Aduan tidak ditemukan.');

        return $report;
    }

    public function file(Request $request, int $kosId): BinaryFileResponse
    {
        $role = $this->role($request, $kosId);
        $file = DB::table('kos_report_files as f')
            ->join('kos_reports as r', 'r.id', '=', 'f.report_id')
            ->where('r.kos_id', $kosId)
            ->where('f.id', (int) $request->route('fileId'))
            ->when($role === 'resident', fn ($q) => $q->where('r.reporter_id', $request->user()->id))
            ->first(['f.file_name', 'f.mime']);
        abort_if($file === null || ! Storage::disk('local')->exists('reports/'.$file->file_name), 404);

        return response()->file(Storage::disk('local')->path('reports/'.$file->file_name), [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function query(Request $request, int $kosId, string $role)
    {
        return DB::table('kos_reports as r')
            ->join('users as u', 'u.id', '=', 'r.reporter_id')
            ->where('r.kos_id', $kosId)
            ->when($role === 'resident', fn ($q) => $q->where('r.reporter_id', $request->user()->id))
            ->select(['r.id', 'r.reporter_id', 'r.title', 'r.body', 'r.status', 'r.created_at', 'r.updated_at', 'u.name as reporter', 'u.avatar_file'])
            ->selectSub(DB::table('kos_report_replies')->selectRaw('count(*)')->whereColumn('report_id', 'r.id'), 'balasan');
    }

    private function role(Request $request, int $kosId): string
    {
        $role = DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $request->user()->id)->value('role');
        abort_if($role === null, 403, 'Kamu bukan anggota kos ini.');

        return (string) $role;
    }
}
