<?php

namespace App\Providers;

use App\Actions\Fortify\ConfirmTwoFactorAuthentication;
use App\Actions\Fortify\DisableTwoFactorAuthentication;
use App\Actions\Fortify\EnableTwoFactorAuthentication;
use App\Actions\Fortify\GenerateNewRecoveryCodes;
use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Auth\AtomicTwoFactorAuthenticationProvider;
use App\Auth\VersionedPasswordBrokerManager;
use App\Http\Controllers\Api\NewPasswordController;
use App\Http\Controllers\Api\PasswordResetLinkController;
use App\Http\Middleware\AtomicThrottleRequests;
use App\Http\Requests\TwoFactorLoginRequest;
use App\Http\Responses\FailedPasswordResetResponse;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordUpdateResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Models\User;
use App\Support\SecurityConfigValidator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication as FortifyConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication as FortifyEnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes as FortifyGenerateNewRecoveryCodes;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable as FortifyRedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordUpdateResponse as PasswordUpdateResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable as RedirectsIfTwoFactorAuthenticatableContract;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider as TwoFactorAuthenticationProviderContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\NewPasswordController as FortifyNewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController as FortifyPasswordResetLinkController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;
use PragmaRX\Google2FA\Google2FA;

class FortifyServiceProvider extends ServiceProvider
{
    private static ?string $dummyPasswordHash = null;

    private static ?string $dummyPasswordHashSignature = null;

    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->singleton(PasswordUpdateResponseContract::class, PasswordUpdateResponse::class);
        $this->app->singleton(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);

        $this->app->singleton(TwoFactorAuthenticationProviderContract::class, function ($app): AtomicTwoFactorAuthenticationProvider {
            return new AtomicTwoFactorAuthenticationProvider(
                $app->make(Google2FA::class),
                $app->make(CacheRepository::class),
            );
        });

        $this->app->scoped(RedirectsIfTwoFactorAuthenticatableContract::class, function ($app): RedirectIfTwoFactorAuthenticatable {
            return $app->make(RedirectIfTwoFactorAuthenticatable::class);
        });

        $this->app->bind(FortifyRedirectIfTwoFactorAuthenticatable::class, RedirectIfTwoFactorAuthenticatable::class);
        $this->app->bind(FortifyDisableTwoFactorAuthentication::class, DisableTwoFactorAuthentication::class);
        $this->app->bind(FortifyEnableTwoFactorAuthentication::class, EnableTwoFactorAuthentication::class);
        $this->app->bind(FortifyConfirmTwoFactorAuthentication::class, ConfirmTwoFactorAuthentication::class);
        $this->app->bind(FortifyGenerateNewRecoveryCodes::class, GenerateNewRecoveryCodes::class);
        $this->app->bind(FortifyPasswordResetLinkController::class, PasswordResetLinkController::class);
        $this->app->bind(FortifyNewPasswordController::class, NewPasswordController::class);
        $this->app->bind(FortifyTwoFactorLoginRequest::class, TwoFactorLoginRequest::class);

        $this->registerVersionedPasswordBroker();
    }

    public function boot(): void
    {
        $this->registerVersionedPasswordBroker();

        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower(trim((string) $request->input(Fortify::username())));
            $password = (string) $request->input('password');

            if ($password === '' || strlen($password) > 128) {
                Hash::check(Str::substr($password, 0, 128), self::dummyPasswordHash());

                return null;
            }

            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($user === null) {
                Hash::check($password, self::dummyPasswordHash());

                return null;
            }

            $verifiedHash = (string) $user->password;

            if (! Hash::check($password, $verifiedHash)) {
                return null;
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => ['Your account has been deactivated.'],
                ]);
            }

            if (config('hashing.rehash_on_login', true) && Hash::needsRehash($verifiedHash)) {
                $newHash = Hash::make($password);
                $updated = User::query()
                    ->whereKey($user->getKey())
                    ->where('password', $verifiedHash)
                    ->update(['password' => $newHash]);

                if ($updated === 0) {
                    return null;
                }

                $user->setRawAttributes(array_merge($user->getAttributes(), [
                    'password' => $newHash,
                ]), true);
            }

            return $user;
        });

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $frontendUrl = SecurityConfigValidator::frontendUrl();

            return $frontendUrl.'/reset-password?token='.urlencode($token).'&email='.urlencode($user->email);
        });

        $this->configureRateLimiting();
        $this->configureFortifyRouteMiddleware();
    }

    private static function dummyPasswordHash(): string
    {
        $signature = json_encode([
            'driver' => config('hashing.driver'),
            'argon' => config('hashing.argon'),
            'bcrypt' => config('hashing.bcrypt'),
        ]);

        if (self::$dummyPasswordHash === null || self::$dummyPasswordHashSignature !== $signature) {
            self::$dummyPasswordHash = Hash::make(Str::random(32));
            self::$dummyPasswordHashSignature = $signature;
        }

        return self::$dummyPasswordHash;
    }

    private function registerVersionedPasswordBroker(): void
    {
        $this->app->loadDeferredProvider('auth.password');

        $this->app->singleton('auth.password', function ($app): VersionedPasswordBrokerManager {
            return new VersionedPasswordBrokerManager($app);
        });

        $this->app->bind('auth.password.broker', function ($app) {
            return $app->make('auth.password')->broker();
        });

        Password::clearResolvedInstance('auth.password');
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input(Fortify::username())));
            $userId = $email !== ''
                ? User::query()->whereRaw('LOWER(email) = ?', [$email])->value('id')
                : null;
            $accountKey = $userId !== null ? 'user:'.$userId : 'email:'.sha1($email);

            return [
                Limit::perMinute(5)->by($accountKey.'|'.$request->ip()),
                Limit::perMinute(15)->by($accountKey),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request): array {
            $isRecovery = filled($request->input('recovery_code'));
            $prefix = $isRecovery ? '2fa-recovery' : '2fa-totp';
            $loginId = $request->hasSession() ? $request->session()->get('login.id') : null;
            $accountOrIp = $loginId !== null ? 'user:'.$loginId : 'ip:'.$request->ip();
            $limits = [
                Limit::perMinute(5)->by($prefix.':'.$accountOrIp),
                Limit::perMinute(5)->by($prefix.'-ip:'.$request->ip()),
            ];

            if ($request->hasSession()) {
                $limits[] = Limit::perMinute(5)->by($prefix.'-session:'.$request->session()->getId());
            }

            return $limits;
        });

        RateLimiter::for('password-reset-request', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by('email:'.sha1($email).'|'.$request->ip());
            }

            return $limits;
        });

        RateLimiter::for('password-reset-redeem', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by('email:'.sha1($email).'|'.$request->ip());
            }

            return $limits;
        });

        RateLimiter::for('current-password-verify', function (Request $request): Limit {
            return Limit::perMinute(5)->by('user:'.($request->user()?->getKey() ?? $request->ip()));
        });

        RateLimiter::for('invitations-preview', function (Request $request): Limit {
            return Limit::perMinute(20)->by('inv-preview:'.$request->ip());
        });

        RateLimiter::for('invitations-accept', function (Request $request): Limit {
            return Limit::perMinute(10)->by('inv-accept:'.$request->ip());
        });

        RateLimiter::for('invitations-admin', function (Request $request): Limit {
            return Limit::perMinute(20)->by('inv-admin:'.($request->user()?->getKey() ?? $request->ip()));
        });

        RateLimiter::for('directory-search', function (Request $request): Limit {
            return Limit::perMinute(60)->by('dir:'.($request->user()?->getKey() ?? $request->ip()));
        });

        RateLimiter::for('auth-sensitive', function (Request $request): Limit {
            return Limit::perMinute(10)->by('auth-sens:'.($request->user()?->getKey() ?? $request->ip()));
        });

        RateLimiter::for('invitations', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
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

            $routes->getByName('password.email')?->middleware('throttle:password-reset-request');
            $routes->getByName('password.update')?->middleware('throttle:password-reset-redeem');

            $confirmPasswordRoute = $routes->getByName('password.confirm.store');
            if ($confirmPasswordRoute !== null) {
                $middleware = array_values(array_filter(
                    (array) ($confirmPasswordRoute->action['middleware'] ?? []),
                    static fn (mixed $item): bool => ! is_string($item) || ! str_starts_with($item, 'throttle:'),
                ));
                $middleware[] = 'throttle:current-password-verify';
                $confirmPasswordRoute->action['middleware'] = array_values(array_unique($middleware));
            }

            $routes->getByName('user-password.update')?->middleware('throttle:current-password-verify');

            foreach (['two-factor.login.store', 'two-factor.login'] as $name) {
                $route = $routes->getByName($name);

                if ($route === null) {
                    continue;
                }

                $middleware = (array) ($route->action['middleware'] ?? []);
                $replaced = false;

                foreach ($middleware as $index => $item) {
                    if ($item === 'throttle:two-factor') {
                        $middleware[$index] = AtomicThrottleRequests::class.':two-factor';
                        $replaced = true;
                    }
                }

                if (! $replaced && $name === 'two-factor.login.store') {
                    $middleware[] = AtomicThrottleRequests::class.':two-factor';
                }

                $route->action['middleware'] = array_values(array_unique($middleware));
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
