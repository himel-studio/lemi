<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\SessionPolicy;
use App\Services\SessionManager;
use App\Support\SecurityConfigValidator;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        Password::defaults(fn () => Password::min(12)
            ->letters()
            ->mixedCase()
            ->numbers());

        Gate::define('sessions.viewOwn', [SessionPolicy::class, 'viewOwn']);
        Gate::define('sessions.revokeOwn', [SessionPolicy::class, 'revokeOwn']);
        Gate::define('sessions.viewForUser', [SessionPolicy::class, 'viewForUser']);
        Gate::define('sessions.revokeForUser', [SessionPolicy::class, 'revokeForUser']);

        if (! $this->app->runningUnitTests()) {
            app(SessionManager::class)->assertSupportedDriver();
        }

        if (! $this->app->environment(['local', 'testing'])) {
            SecurityConfigValidator::validateMailConfig();
        }

        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard !== 'web' || ! $event->user instanceof User) {
                return;
            }

            if (! request()->hasSession()) {
                return;
            }

            request()->session()->put('auth.session_version', (int) $event->user->auth_version);

            $guard = Auth::guard('web');

            if (method_exists($guard, 'viaRemember') && $guard->viaRemember()) {
                request()->session()->put('auth.two_factor_verified', false);
            }
        });
    }
}
