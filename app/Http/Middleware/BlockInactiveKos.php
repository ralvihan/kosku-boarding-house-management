<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class BlockInactiveKos
{
    public function handle(Request $request, Closure $next): Response
    {
        $kosId = $request->route()?->parameter('kosId');

        if ($kosId !== null && $request->user() && ! $request->is('admin/*', 'api/admin/*', 'api/public/*')) {
            $blocked = DB::table('kos_members as m')
                ->join('kos as k', 'k.id', '=', 'm.kos_id')
                ->where('m.user_id', $request->user()->id)
                ->where('k.id', (int) $kosId)
                ->where('k.status', 'inactive')
                ->whereIn('m.role', ['owner', 'manager'])
                ->exists();
            abort_if($blocked, 403, 'Kos ini sudah dinonaktifkan.');
        }

        return $next($request);
    }
}
