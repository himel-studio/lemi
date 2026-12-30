<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;

class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    public function __invoke($user)
    {
        if (! $user instanceof User) {
            parent::__invoke($user);

            return;
        }

        $lockedUser = DB::transaction(function () use ($user): ?User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isAdmin()) {
                abort(403, 'Admin accounts cannot disable two-factor authentication.');
            }

            if (is_null($locked->two_factor_secret) &&
                is_null($locked->two_factor_recovery_codes) &&
                is_null($locked->two_factor_confirmed_at)) {
                return null;
            }

            $attributes = [
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_timestep' => null,
                'two_factor_version' => (int) $locked->two_factor_version + 1,
                'recovery_codes_version' => (int) $locked->recovery_codes_version + 1,
                'auth_version' => (int) $locked->auth_version + 1,
            ];

            if (Fortify::confirmsTwoFactorAuthentication() || ! is_null($locked->two_factor_confirmed_at)) {
                $attributes['two_factor_confirmed_at'] = null;
            }

            $locked->forceFill($attributes)->save();

            return $locked;
        });

        if ($lockedUser === null) {
            return;
        }

        if (request()->hasSession()) {
            request()->session()->put('auth.session_version', (int) $lockedUser->auth_version);
            request()->session()->put('auth.two_factor_verified', false);
        }

        $user->forceFill([
            'two_factor_secret' => $lockedUser->two_factor_secret,
            'two_factor_recovery_codes' => $lockedUser->two_factor_recovery_codes,
            'two_factor_confirmed_at' => $lockedUser->two_factor_confirmed_at,
            'two_factor_last_timestep' => $lockedUser->two_factor_last_timestep,
            'two_factor_version' => $lockedUser->two_factor_version,
            'recovery_codes_version' => $lockedUser->recovery_codes_version,
            'auth_version' => $lockedUser->auth_version,
        ])->syncOriginalAttributes([
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'two_factor_last_timestep',
            'two_factor_version',
            'recovery_codes_version',
            'auth_version',
        ]);

        TwoFactorAuthenticationDisabled::dispatch($lockedUser);
    }
}
