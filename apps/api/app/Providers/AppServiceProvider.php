<?php

namespace App\Providers;

use App\Policies\SessionPolicy;
use Illuminate\Http\Resources\Json\JsonResource;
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
    }
}
