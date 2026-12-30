<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationService;
use App\Services\PromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PromotionController extends Controller
{
    public function ownerPage(Request $request, int $kosId, PromotionService $promotions): InertiaResponse
    {
        return Inertia::render('KosPromotion', [
            'kosId' => $kosId,
            'overview' => $promotions->overview($kosId, $this->user($request)),
        ]);
    }

    public function ownerDetail(Request $request, int $kosId, int $promotionId, PromotionService $promotions): InertiaResponse
    {
        $overview = $promotions->overview($kosId, $this->user($request));
        $promosi = collect($overview['history'])->first(fn ($item) => (int) data_get($item, 'id') === $promotionId);
        abort_if($promosi === null, 404, 'Promosi tidak ditemukan.');

        return Inertia::render('PromosiDetail', ['kosId' => $kosId, 'promosi' => $promosi, 'harian' => $this->harian($promotionId, $promosi)]);
    }

    public function adminDetail(Request $request, int $promotionId, PromotionService $promotions): InertiaResponse
    {
        $promosi = collect($promotions->promotions($this->user($request)))
            ->first(fn ($item) => (int) data_get($item, 'id') === $promotionId);
        abort_if($promosi === null, 404, 'Promosi tidak ditemukan.');

        return Inertia::render('PromosiDetail', [
            'kosName' => data_get($promosi, 'kos_name'),
            'pengaju' => $this->pengaju($promotionId),
            'promosi' => $promosi,
            'harian' => $this->harian($promotionId, $promosi),
        ]);
    }

    private function pengaju(int $promotionId): array
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $data = $db::table('kos_promotions as p')
            ->join('kos as k', 'k.id', '=', 'p.kos_id')
            ->join('users as u', 'u.id', '=', 'p.owner_id')
            ->where('p.id', $promotionId)
            ->first([
                'k.id as kos_id', 'k.name as kos_name', 'k.address', 'k.district', 'k.city', 'k.contact_phone', 'k.is_listed',
                'u.name', 'u.email', 'u.phone', 'u.avatar_file', 'u.created_at as joined_at',
            ]);
        abort_if($data === null, 404, 'Data pengaju tidak ditemukan.');

        $avatar = preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', (string) $data->avatar_file) === 1
            ? '/api/public/avatars/'.$data->avatar_file
            : null;

        return [
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'avatar_url' => $avatar,
            'joined_at' => $data->joined_at === null ? null : (string) $data->joined_at,
            'kos_id' => (int) $data->kos_id,
            'kos_name' => $data->kos_name,
            'address' => collect([$data->address, $data->district, $data->city])->filter()->implode(', '),
            'contact_phone' => $data->contact_phone,
            'is_listed' => (bool) $data->is_listed,
            'rooms' => $db::table('rooms')->where('kos_id', $data->kos_id)->count(),
            'residents' => $db::table('tenancies')->where('kos_id', $data->kos_id)->where('status', 'active')->count(),
        ];
    }

    private function harian(int $promotionId, mixed $promosi): array
    {
        // Tayangan dan klik per hari, sepanjang masa promosi.
        $events = \Illuminate\Support\Facades\DB::table('kos_promotion_events')
            ->where('promotion_id', $promotionId)
            ->get(['event_type', 'occurred_at'])
            ->groupBy(static fn ($event): string => substr((string) $event->occurred_at, 0, 10));
        $harian = [];
        $akhir = data_get($promosi, 'expires_at');
        if (data_get($promosi, 'status') === 'approved' && $akhir !== null) {
            $selesai = \Illuminate\Support\Carbon::parse($akhir);
            $hari = \Illuminate\Support\Carbon::parse(data_get($promosi, 'starts_at') ?? $selesai->copy()->subDays((int) data_get($promosi, 'duration_days')))->startOfDay();
            for (; $hari->lte($selesai); $hari->addDay()) {
                $isi = $events->get($hari->toDateString(), collect());
                $harian[] = ['tanggal' => $hari->toDateString(), 'label' => $hari->copy()->locale('id')->translatedFormat('j M'), 'a' => $isi->where('event_type', 'view')->count(), 'b' => $isi->where('event_type', 'click')->count()];
            }
        }

        return $harian;
    }

    public function ownerOverview(Request $request, int $kosId, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->overview($kosId, $this->user($request))]);
    }

    public function submit(
        Request $request,
        int $kosId,
        PromotionService $promotions,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'method' => ['required', 'string', 'max:20'],
            'package_id' => ['required', 'integer'],
        ]);
        $promotionId = $promotions->submit(
            $kosId,
            $this->user($request),
            $input['proof'],
            $input['method'],
            (int) $input['package_id'],
            $notifications,
        );

        return response()->json(['data' => ['id' => $promotionId]], 201);
    }

    public function adminPage(Request $request, PromotionService $promotions): InertiaResponse
    {
        return Inertia::render('AdminPromotions', $promotions->adminOverview($this->user($request)));
    }

    public function adminList(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->promotions($this->user($request))]);
    }

    public function adminMetrics(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->analyticsForAdmin($this->user($request))]);
    }

    public function adminSettings(Request $request, PromotionService $promotions): JsonResponse
    {
        return response()->json(['data' => $promotions->settingsForAdmin($this->user($request))]);
    }

    public function updateMethod(Request $request, string $code, PromotionService $promotions): Response
    {
        $input = $request->validate([
            'account_number' => ['required', 'string', 'regex:/\A[0-9]{5,30}\z/'],
            'account_name' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ], ['account_number.regex' => 'Nomor hanya boleh angka, 5 sampai 30 digit.']);
        $promotions->updateMethod($this->user($request), $code, $input);

        return response()->noContent();
    }

    public function updateLogo(Request $request, string $code, PromotionService $promotions): Response
    {
        $input = $request->validate(
            ['logo' => ['required', 'file', 'mimes:png', 'max:1024']],
            ['logo.mimes' => 'Logo harus berformat PNG.', 'logo.max' => 'Ukuran logo maksimal 1 MB.'],
        );
        $promotions->updateLogo($this->user($request), $code, $input['logo']);

        return response()->noContent();
    }

    public function decide(
        Request $request,
        int $promotionId,
        PromotionService $promotions,
        NotificationService $notifications,
    ): Response {
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $promotions->decide(
            $promotionId,
            $this->user($request),
            (bool) $input['approve'],
            isset($input['note']) ? (string) $input['note'] : null,
            $notifications,
        );

        return response()->noContent();
    }

    public function pause(
        Request $request,
        int $promotionId,
        PromotionService $promotions,
        NotificationService $notifications,
    ): Response {
        $input = $request->validate(['paused' => ['required', 'boolean']]);
        $promotions->pause($promotionId, $this->user($request), (bool) $input['paused'], $notifications);

        return response()->noContent();
    }

    public function proof(Request $request, int $promotionId, PromotionService $promotions): SymfonyResponse
    {
        $path = $promotions->proofPath($promotionId, $this->user($request));
        $disk = Storage::disk('local');
        $response = response()->file($disk->path($path), [
            'Content-Type' => strtolower((string) $disk->mimeType($path)),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
