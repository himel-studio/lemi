<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes as FortifyGenerateNewRecoveryCodes;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

class GenerateNewRecoveryCodes extends FortifyGenerateNewRecoveryCodes
{
    public function __invoke($user)
    {
        if (! $user instanceof User) {
            parent::__invoke($user);

            return;
        }

        $lockedUser = DB::transaction(function () use ($user): User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(Collection::times(8, function () {
                    return RecoveryCode::generate();
                })->all())),
                'recovery_codes_version' => (int) $locked->recovery_codes_version + 1,
            ])->save();

            return $locked;
        });

        $user->forceFill([
            'two_factor_recovery_codes' => $lockedUser->two_factor_recovery_codes,
            'recovery_codes_version' => $lockedUser->recovery_codes_version,
        ])->syncOriginalAttributes([
            'two_factor_recovery_codes',
            'recovery_codes_version',
        ]);

        RecoveryCodesGenerated::dispatch($lockedUser);
    }
}
