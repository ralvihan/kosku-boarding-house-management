<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * URL halaman kos memakai slug, sedangkan controller tetap menerima ID.
 */
class ResolveKosSlug
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $value = $route?->parameter('kosId');

        if ($value === null || $request->is('api/*', 'admin/*')) {
            return $next($request);
        }

        if (ctype_digit((string) $value)) {
            // Tautan lama berbasis ID dialihkan ke slug, khusus anggota kos.
            $slug = $request->isMethod('GET') && $request->user()
                ? DB::table('kos_members as m')->join('kos as k', 'k.id', '=', 'm.kos_id')
                    ->where('m.user_id', $request->user()->id)->where('k.id', (int) $value)
                    ->value('k.slug')
                : null;

            if ($slug !== null) {
                $query = $request->getQueryString();

                return redirect('/'.preg_replace('#^properties/\d+#', "properties/{$slug}", $request->path()).($query ? "?{$query}" : ''));
            }

            return $next($request);
        }

        $id = DB::table('kos')->where('slug', $value)->value('id');
        abort_if($id === null, 404);
        $route->setParameter('kosId', (int) $id);

        return $next($request);
    }
}

