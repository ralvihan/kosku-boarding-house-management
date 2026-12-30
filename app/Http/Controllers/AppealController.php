<?php

namespace App\Http\Controllers;

use App\Services\AppealService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AppealController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_super_admin, 403);

        $rows = DB::table('kos_registration_requests as r')
            ->join('kos as k', 'k.id', '=', 'r.kos_id')
            ->join('users as u', 'u.id', '=', 'r.applicant_id')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('kos_appeal_messages as m')->whereColumn('m.request_id', 'r.id'))
            ->get(['r.id', 'r.kos_id', 'r.status', 'r.created_at', 'k.name as kos_name', 'u.name as applicant', 'u.avatar_file'])
            ->map(function ($row): array {
                $state = $this->state($row);

                return [
                    'id' => $row->id,
                    'kos_name' => $row->kos_name,
                    'applicant' => $row->applicant,
                    'applicant_avatar_url' => preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) ($row->avatar_file)) === 1 ? '/api/public/avatars/'.$row->avatar_file : null,
                    'created_at' => (string) $row->created_at,
                    'type' => $state['type'],
                    'open' => $state['open'],
                    'accepted' => $state['accepted'],
                    'closed' => $state['closed'] !== null,
                    'waiting' => $state['open'] && ! $this->lastMessage($row->id, $state['context'])?->is_admin,
                ];
            })
            ->sortByDesc('waiting')
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function adminList(Request $request): InertiaResponse
    {
        abort_unless($request->user()->is_super_admin, 403);

        return Inertia::render('AdminAppealList');
    }

    public function suspension(Request $request, int $kosId, AppealService $appeals): RedirectResponse
    {
        $owner = DB::table('kos_members')->where('kos_id', $kosId)->where('user_id', $request->user()->id)->where('role', 'owner')->exists();
        abort_unless($owner, 403, 'Hanya pemilik kos yang dapat mengajukan banding.');
        abort_unless(DB::table('kos')->where('id', $kosId)->value('status') === 'suspended', 409, 'Kos ini tidak sedang ditangguhkan.');

        return redirect('/appeals/'.$appeals->requestForKos($kosId, $request->user()->id));
    }

    public function page(Request $request, int $requestId): InertiaResponse
    {
        [$row] = $this->find($request, $requestId);
        $admin = $request->is('admin/*');
        abort_if($admin && ! $request->user()->is_super_admin, 403);

        $state = $this->state($row);
        $kos = DB::table('kos')->where('id', $row->kos_id)->first(['status', 'status_note']);

        return Inertia::render('AppealDetail', [
            'requestId' => $requestId,
            'kosName' => $row->kos_name,
            'status' => $state['type'] === 'suspension' ? $kos->status : $row->status,
            'type' => $state['type'],
            'reviewNote' => $state['type'] === 'suspension' ? $kos->status_note : $row->review_note,
            'city' => DB::table('kos')->where('id', $row->kos_id)->value('city'),
            'createdAt' => (string) $row->created_at,
            'reviewedAt' => $row->reviewed_at,
            'applicant' => DB::table('users')->where('id', $row->applicant_id)->value('name'),
            'backUrl' => $admin ? '/admin/appeals' : '/approval-history',
        ]);
    }

    public function show(Request $request, int $requestId): JsonResponse
    {
        [$row, $isAdmin] = $this->find($request, $requestId);
        $state = $this->state($row);
        $last = $this->lastMessage($requestId, $state['context']);
        $closed = $state['closed'];
        $open = $state['open'];
        $messages = DB::table('kos_appeal_messages as m')->join('users as u', 'u.id', '=', 'm.sender_id')
            ->where('m.request_id', $requestId)->where('m.context', $state['context'])->where('m.kind', 'message')->orderBy('m.id')
            ->get(['m.id', 'm.body', 'm.is_admin', 'm.kind', 'm.created_at', 'u.name as sender']);

        return response()->json(['data' => [
            'messages' => $messages->map(fn ($message) => [...(array) $message, 'is_admin' => (bool) $message->is_admin]),
            'is_admin' => $isAdmin,
            'closed' => $closed !== null,
            'closed_note' => $closed?->body,
            'closed_at' => $closed?->created_at,
            'can_reply' => $open && ($isAdmin ? $last !== null : ($last === null || (bool) $last->is_admin)),
            'can_remind' => $open && ! $isAdmin && $last !== null && ! $last->is_admin && ! $this->reminded($requestId, $state['context']),
            'can_approve' => $open && $isAdmin && $last !== null,
        ]]);
    }

    public function store(Request $request, int $requestId, NotificationService $notifications): JsonResponse
    {
        $input = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $requestId, $input, $notifications): void {
            [$row, $isAdmin] = $this->find($request, $requestId, true);
            $state = $this->state($row);
            $last = $this->lastMessage($requestId, $state['context']);
            abort_unless($state['open'], 409, 'Banding sudah ditutup.');
            abort_unless($isAdmin ? $last !== null : ($last === null || $last->is_admin), 409, 'Tunggu balasan admin dulu.');
            $this->add($requestId, $state['context'], $request->user()->id, $isAdmin, 'message', trim($input['body']));

            if ($isAdmin) {
                $notifications->notifyUser($row->applicant_id, null, 'request', 'Admin membalas banding kamu', $row->kos_name, "/appeals/{$requestId}");
            } else {
                $notifications->notifySuperAdmins($state['type'] === 'suspension' ? 'Banding penangguhan kos' : 'Banding pengajuan kos', $row->kos_name, "/admin/appeals/{$requestId}");
            }
        });

        return response()->json(['data' => true], 201);
    }

    public function remind(Request $request, int $requestId, NotificationService $notifications): JsonResponse
    {
        DB::transaction(function () use ($request, $requestId, $notifications): void {
            [$row, $isAdmin] = $this->find($request, $requestId, true);
            $state = $this->state($row);
            $last = $this->lastMessage($requestId, $state['context']);
            abort_unless(! $isAdmin && $state['open'] && $last && ! $last->is_admin, 409, 'Pengingat tidak tersedia.');
            abort_if($this->reminded($requestId, $state['context']), 409, 'Pengingat sudah dikirim. Silakan tunggu balasan admin.');
            $this->add($requestId, $state['context'], $request->user()->id, false, 'reminder', 'Mengingatkan admin untuk membalas banding ini.');
            $notifications->notifySuperAdmins('Pengingat banding', $row->kos_name, "/admin/appeals/{$requestId}");
        });

        return response()->json(['data' => true]);
    }

    public function approve(Request $request, int $requestId, NotificationService $notifications): JsonResponse
    {
        DB::transaction(function () use ($request, $requestId, $notifications): void {
            [$row, $isAdmin] = $this->find($request, $requestId, true);
            $state = $this->state($row);
            abort_unless($isAdmin && $state['open'], 409, 'Banding tidak bisa disetujui.');

            if ($state['type'] === 'suspension') {
                $this->add($requestId, $state['context'], $request->user()->id, true, 'accepted', '');
                DB::table('kos')->where('id', $row->kos_id)->update(['status' => 'verified', 'status_note' => null, 'is_listed' => true, 'updated_at' => now()]);
                $notifications->notifyUser($row->applicant_id, $row->kos_id, 'request', 'Banding diterima', "Penangguhan {$row->kos_name} sudah dicabut.", '/dashboard');

                return;
            }

            DB::table('kos_members')->updateOrInsert(
                ['kos_id' => $row->kos_id, 'user_id' => $row->applicant_id],
                ['role' => 'owner', 'created_at' => now()],
            );
            DB::table('kos_registration_requests')->where('id', $requestId)->update(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            DB::table('kos')->where('id', $row->kos_id)->update(['status' => 'verified', 'is_listed' => true]);
            $notifications->notifyUser($row->applicant_id, $row->kos_id, 'request', 'Banding diterima', "{$row->kos_name} sudah disetujui.", '/dashboard');
        });

        return response()->json(['data' => true]);
    }

    public function reject(Request $request, int $requestId, NotificationService $notifications): JsonResponse
    {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        DB::transaction(function () use ($request, $requestId, $input, $notifications): void {
            [$row, $isAdmin] = $this->find($request, $requestId, true);
            $state = $this->state($row);
            abort_unless($isAdmin && $state['open'], 409, 'Banding sudah ditutup.');
            $this->add($requestId, $state['context'], $request->user()->id, true, 'closed', trim($input['note'] ?? ''));

            if ($state['type'] === 'registration') {
                DB::table('kos_registration_requests')->where('id', $requestId)->update(['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            }

            $notifications->notifyUser($row->applicant_id, null, 'request', 'Banding ditolak', $row->kos_name, "/appeals/{$requestId}");
        });

        return response()->json(['data' => true]);
    }

    public function history(Request $request): InertiaResponse
    {
        $rows = DB::table('kos_registration_requests as r')
            ->join('kos as k', 'k.id', '=', 'r.kos_id')
            ->where('r.applicant_id', $request->user()->id)
            ->orderByDesc('r.id')
            ->get(['r.id', 'r.status', 'r.review_note', 'r.created_at', 'r.reviewed_at', 'k.name as kos_name', 'k.city'])
            ->map(fn ($row) => [
                ...(array) $row,
                'has_appeal' => DB::table('kos_appeal_messages')->where('request_id', $row->id)->exists(),
            ]);

        return Inertia::render('ApprovalHistory', ['requests' => $rows]);
    }

    private function find(Request $request, int $requestId, bool $lock = false): array
    {
        $row = DB::table('kos_registration_requests')->where('id', $requestId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if($row === null, 404);
        $isAdmin = (bool) $request->user()->is_super_admin && $row->applicant_id !== $request->user()->id;
        abort_unless($isAdmin || $row->applicant_id === $request->user()->id, 403);
        $row->kos_name = DB::table('kos')->where('id', $row->kos_id)->value('name');

        return [$row, $isAdmin];
    }

    private function state(object $row): array
    {
        return app(AppealService::class)->state($row);
    }

    private function lastMessage(int $requestId, string $context): ?object
    {
        return DB::table('kos_appeal_messages')->where('request_id', $requestId)->where('context', $context)->where('kind', 'message')->orderByDesc('id')->first();
    }

    private function reminded(int $requestId, string $context): bool
    {
        return DB::table('kos_appeal_messages')->where('request_id', $requestId)->where('context', $context)->where('kind', 'reminder')
            ->where('id', '>', $this->lastMessage($requestId, $context)?->id ?? 0)->exists();
    }

    private function add(int $requestId, string $context, int $userId, bool $isAdmin, string $kind, string $body): void
    {
        DB::table('kos_appeal_messages')->insert([
            'request_id' => $requestId,
            'context' => $context,
            'sender_id' => $userId,
            'is_admin' => $isAdmin,
            'kind' => $kind,
            'body' => $body,
            'created_at' => now(),
        ]);
    }
}
