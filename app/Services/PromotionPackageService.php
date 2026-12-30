<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PromotionPackageService
{
    public function all(bool $activeOnly = false): array
    {
        return DB::table('kos_promotion_packages')
            ->when($activeOnly, static fn ($query) => $query->where('is_active', true))
            ->orderByDesc('id')
            ->get()
            ->map(static fn (\stdClass $package): array => [
                'id' => (int) $package->id,
                'title' => $package->title,
                'description' => $package->description,
                'banner_url' => self::bannerUrl($package->banner_file),
                'price' => (int) $package->price,
                'duration_days' => (int) $package->duration_days,
                'is_active' => (bool) $package->is_active,
            ])
            ->all();
    }

    public static function bannerUrl(?string $file): ?string
    {
        return $file === null ? null : '/images/promo/'.$file;
    }

    public function save(?int $id, array $data, ?UploadedFile $banner, NotificationService $notifications): void
    {
        $old = $id === null ? null : DB::table('kos_promotion_packages')->where('id', $id)->first();
        abort_if($id !== null && $old === null, 404, 'Paket tidak ditemukan.');

        if ($banner !== null) {
            $data['banner_file'] = bin2hex(random_bytes(16)).'.'.$banner->extension();
            $banner->move(public_path('images/promo'), $data['banner_file']);
        }
        $data['updated_at'] = now();

        if ($old !== null) {
            DB::table('kos_promotion_packages')->where('id', $id)->update($data);
            if ($banner !== null) {
                $this->deleteBanner($old->banner_file);
            }

            return;
        }

        DB::table('kos_promotion_packages')->insert($data + ['created_at' => now()]);
        if ($data['is_active']) {
            $this->announce($data['title'], $notifications);
        }
    }

    public function toggle(int $id): void
    {
        $package = DB::table('kos_promotion_packages')->where('id', $id)->first(['is_active']);
        abort_if($package === null, 404, 'Paket tidak ditemukan.');
        DB::table('kos_promotion_packages')->where('id', $id)->update(['is_active' => ! $package->is_active, 'updated_at' => now()]);
    }

    public function delete(int $id): void
    {
        $package = DB::table('kos_promotion_packages')->where('id', $id)->first();
        abort_if($package === null, 404, 'Paket tidak ditemukan.');
        abort_if(
            DB::table('kos_promotions')->where('package_id', $id)->exists(),
            409,
            'Paket sudah pernah dibeli, jadi hanya bisa dinonaktifkan.',
        );
        DB::table('kos_promotion_packages')->where('id', $id)->delete();
        $this->deleteBanner($package->banner_file);
    }

    private function deleteBanner(?string $file): void
    {
        if ($file !== null && is_file($path = public_path('images/promo/'.$file))) {
            unlink($path);
        }
    }

    /** Pemilik dan pengelola saja, penghuni tidak. */
    private function announce(string $title, NotificationService $notifications): void
    {
        $members = DB::table('kos_members as member')
            ->join('kos', 'kos.id', '=', 'member.kos_id')
            ->whereIn('member.role', ['owner', 'manager'])
            ->where('kos.status', 'verified')
            ->orderBy('member.kos_id')
            ->get(['member.user_id', 'member.kos_id', 'member.role'])
            ->unique('user_id');

        foreach ($members as $member) {
            $notifications->notifyUser(
                (int) $member->user_id,
                (int) $member->kos_id,
                'request',
                'Paket promosi baru',
                $title.' sudah tersedia.',
                // Pengajuan hanya bisa dilakukan pemilik.
                '/kos/'.(int) $member->kos_id.($member->role === 'owner' ? '/promotion' : '/dashboard'),
            );
        }
    }
}
