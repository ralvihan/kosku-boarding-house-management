<?php

use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            AuthenticateSession::class,
            HandleAppearance::class,
            \App\Http\Middleware\ResolveKosSlug::class,
            \App\Http\Middleware\BlockInactiveKos::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\NotifyActivity::class,
        ]);

        $middleware->alias([
            'security.headers' => SecurityHeaders::class,
            'admin.two-factor' => EnsureTwoFactorEnabled::class,
        ]);

        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Error halaman tampil penuh, bukan kotak modal bawaan Inertia.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $hidden = [403, 404, 429, 503];
            if (! config('app.debug')) {
                $hidden[] = 500;
            }
            if ($request->is('api/*') || ! in_array($status, $hidden, true)) {
                return $response;
            }

            return Inertia::render('Error', [
                'status' => $status,
                'message' => $status === 403 && $e->getMessage() !== '' ? $e->getMessage() : null,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
