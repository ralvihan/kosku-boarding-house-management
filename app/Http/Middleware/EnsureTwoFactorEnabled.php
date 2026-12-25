<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            app()->isProduction()
            && $user !== null
            && $user->is_super_admin
            && $user->two_factor_confirmed_at === null
        ) {
            return redirect()
                ->route('security.edit')
                ->with('status', 'Aktifkan autentikasi dua faktor sebelum mengakses fitur administrator.');
        }

        return $next($request);
    }
}
