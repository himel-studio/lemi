<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication as FortifyEnableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

class EnableTwoFactorAuthentication extends FortifyEnableTwoFactorAuthentication
{
    public function __invoke($user, $force = false): void
    {
        if (! $user instanceof User) {
            parent::__invoke($user, $force);

            return;
        }

        $lockedUser = DB::transaction(function () use ($user, $force): ?User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->hasEnabledTwoFactorAuthentication()) {
                abort(403, 'Two-factor authentication is already confirmed.');
            }

            if (! empty($locked->two_factor_secret) && $force !== true) {
                return null;
            }

            $secretLength = (int) config('fortify-options.two-factor-authentication.secret-length', 16);

            $locked->forceFill([
                'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->provider->generateSecretKey($secretLength)),
                'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(Collection::times(8, function () {
                    return RecoveryCode::generate();
                })->all())),
                'two_factor_version' => (int) $locked->two_factor_version + 1,
                'recovery_codes_version' => (int) $locked->recovery_codes_version + 1,
                'two_factor_last_timestep' => null,
            ])->save();

            return $locked;
        });

        if ($lockedUser === null) {
            return;
        }

        $user->forceFill([
            'two_factor_secret' => $lockedUser->two_factor_secret,
            'two_factor_recovery_codes' => $lockedUser->two_factor_recovery_codes,
            'two_factor_version' => $lockedUser->two_factor_version,
            'recovery_codes_version' => $lockedUser->recovery_codes_version,
            'two_factor_last_timestep' => $lockedUser->two_factor_last_timestep,
        ])->syncOriginalAttributes([
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_version',
            'recovery_codes_version',
            'two_factor_last_timestep',
        ]);

        TwoFactorAuthenticationEnabled::dispatch($lockedUser);
    }
}
