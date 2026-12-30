<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            ...$this->roleInfo($request),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profil Anda berhasil diperbarui.']);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function roleInfo(Request $request): array
    {
        $user = $request->user();
        $member = DB::table('kos_members as m')->join('kos as k', 'k.id', '=', 'm.kos_id')
            ->where('m.user_id', $user->id)
            ->orderByRaw("CASE m.role WHEN 'owner' THEN 1 WHEN 'manager' THEN 2 ELSE 3 END")
            ->first(['m.role', 'k.name', 'k.address', 'k.city']);
        $role = $user->is_super_admin ? 'Administrator'
            : (['owner' => 'Pemilik', 'manager' => 'Pengelola', 'resident' => 'Penghuni'][$member->role ?? ''] ?? 'Pengguna');

        return [
            'role' => $role,
            'verified' => $user->is_super_admin || ($member->role ?? null) === 'owner',
            'joinedAt' => $user->created_at?->translatedFormat('d F Y'),
                        'address' => ($member->role ?? null) === 'resident'
                ? "{$member->name}, {$member->address}, {$member->city}"
                : '-',
        ];
    }
}
