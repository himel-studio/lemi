<?php

namespace App\Providers;

use App\Actions\Fortify\DisableTwoFactorAuthentication;
use App\Actions\Fortify\EnableTwoFactorAuthentication;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Controllers\Api\PasswordResetLinkController;
use App\Http\Requests\TwoFactorLoginRequest;
use App\Http\Responses\FailedPasswordResetResponse;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordUpdateResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication as FortifyEnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordUpdateResponse as PasswordUpdateResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController as FortifyPasswordResetLinkController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->singleton(PasswordUpdateResponseContract::class, PasswordUpdateResponse::class);
        $this->app->singleton(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);
        $this->app->bind(FortifyDisableTwoFactorAuthentication::class, DisableTwoFactorAuthentication::class);
        $this->app->bind(FortifyEnableTwoFactorAuthentication::class, EnableTwoFactorAuthentication::class);
        $this->app->bind(FortifyPasswordResetLinkController::class, PasswordResetLinkController::class);
        $this->app->bind(FortifyTwoFactorLoginRequest::class, TwoFactorLoginRequest::class);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower(trim((string) $request->input(Fortify::username())));
            $password = (string) $request->input('password');

            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if (! $user || ! Hash::check($password, $user->password)) {
                return null;
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => ['Your account has been deactivated.'],
                ]);
            }

            if (config('hashing.rehash_on_login', true) && Hash::needsRehash($user->password)) {
                $user->forceFill([
                    'password' => $password,
                ])->save();
            }

            return $user;
        });

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $frontendUrl = rtrim((string) config('app.frontend_url'), '/');

            return $frontendUrl.'/reset-password?token='.urlencode($token).'&email='.urlencode($user->email);
        });

        $this->configureRateLimiting();
        $this->configureFortifyRouteMiddleware();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input(Fortify::username())));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $key = $request->hasSession()
                ? (string) $request->session()->get('login.id', $request->ip())
                : (string) $request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('password-reset', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(10)->by((string) $request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by($email.'|'.$request->ip());
            }

            return $limits;
        });

        RateLimiter::for('invitations', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('auth-sensitive', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) ($request->user()?->getKey() ?? $request->ip()));
        });
    }

    private function configureFortifyRouteMiddleware(): void
    {
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            $routes = Route::getRoutes();
            $routes->refreshNameLookups();
            $authMiddleware = config('fortify.auth_middleware', 'auth').':'.config('fortify.guard');

            $activeRoutes = [
                'user-password.update',
                'password.confirm.store',
                'password.confirmation',
                'two-factor.enable',
                'two-factor.confirm',
                'two-factor.disable',
                'two-factor.qr-code',
                'two-factor.secret-key',
                'two-factor.recovery-codes',
                'two-factor.regenerate-recovery-codes',
            ];

            foreach ($activeRoutes as $name) {
                $route = $routes->getByName($name);

                if ($route === null) {
                    continue;
                }

                $middleware = (array) ($route->action['middleware'] ?? []);
                $authIndex = array_search($authMiddleware, $middleware, true);
                $insert = $name === 'user-password.update' ? ['active', 'admin.2fa'] : ['active'];

                if ($authIndex !== false) {
                    array_splice($middleware, $authIndex + 1, 0, $insert);
                } else {
                    $middleware = array_merge($middleware, $insert);
                }

                $route->action['middleware'] = array_values(array_unique($middleware));
            }

            foreach (['password.email', 'password.update'] as $name) {
                $routes->getByName($name)?->middleware('throttle:password-reset');
            }

            foreach ([
                'user-password.update',
                'two-factor.enable',
                'two-factor.confirm',
                'two-factor.disable',
                'two-factor.regenerate-recovery-codes',
            ] as $name) {
                $routes->getByName($name)?->middleware('throttle:auth-sensitive');
            }
        });
    }
}
