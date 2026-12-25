<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\KosRegistrationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KosDashboardController extends Controller
{
    public function __invoke(Request $request, KosRegistrationService $kos): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return Inertia::render('Dashboard', [
            'kos' => $kos->memberships($user),
            'requests' => $kos->requests($user),
            'isPlatformAdmin' => (bool) $user->is_super_admin,
        ]);
    }
}
