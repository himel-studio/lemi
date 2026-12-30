<?php

use App\Http\Middleware\EnsureAdminHasTwoFactor;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SuppressSessionCookieOnCsrfFailure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::get('/', fn () => response()->json([
                'name' => config('app.name'),
                'status' => 'ok',
            ]));

            Route::get('/up', fn () => response()->json([
                'status' => 'ok',
            ]));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ForceJsonResponse::class);
        $middleware->prepend(SuppressSessionCookieOnCsrfFailure::class);
        $middleware->statefulApi();
        $middleware->authenticateSessions();

        $trustedProxies = env('TRUSTED_PROXIES');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $proxies = array_values(array_filter(
                array_map('trim', explode(',', $trustedProxies)),
                static fn (string $proxy): bool => $proxy !== '' && $proxy !== '*' && $proxy !== '**',
            ));

            if ($proxies !== []) {
                $middleware->trustProxies(at: $proxies);
            }
        }

        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'admin.2fa' => EnsureAdminHasTwoFactor::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
    })->create();
