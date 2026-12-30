<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\PromotionPackageService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PromotionPackageController extends Controller
{
    public function form(Request $request, PromotionPackageService $packages, ?int $packageId = null): InertiaResponse
    {
        $this->admin($request);
        $package = $packageId === null ? null : collect($packages->all())->firstWhere('id', $packageId);
        abort_if($packageId !== null && $package === null, 404, 'Paket tidak ditemukan.');

        return Inertia::render('AdminPromoPackageForm', ['paket' => $package]);
    }

    public function save(Request $request, PromotionPackageService $packages, NotificationService $notifications, ?int $packageId = null): Response
    {
        $this->admin($request);
        $input = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'is_active' => ['required', 'boolean'],
            'banner' => [$packageId === null ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'banner.required' => 'Banner iklan wajib diunggah.',
            'banner.max' => 'Ukuran banner maksimal 3 MB.',
            'price.min' => 'Harga minimal Rp1.000.',
        ]);
        unset($input['banner']);
        $input['is_active'] = (bool) $input['is_active'];
        $packages->save($packageId, $input, $request->file('banner'), $notifications);

        return response()->noContent();
    }

    public function toggle(Request $request, int $packageId, PromotionPackageService $packages): Response
    {
        $this->admin($request);
        $packages->toggle($packageId);

        return response()->noContent();
    }

    public function destroy(Request $request, int $packageId, PromotionPackageService $packages): Response
    {
        $this->admin($request);
        $packages->delete($packageId);

        return response()->noContent();
    }

    private function admin(Request $request): void
    {
        abort_unless((bool) $request->user()?->is_super_admin, 403, 'Akses khusus admin platform.');
    }
}
