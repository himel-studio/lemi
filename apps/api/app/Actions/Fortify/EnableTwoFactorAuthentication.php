<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication as FortifyEnableTwoFactorAuthentication;

class EnableTwoFactorAuthentication extends FortifyEnableTwoFactorAuthentication
{
    public function __invoke($user, $force = false): void
    {
        if ($user instanceof User && $user->hasEnabledTwoFactorAuthentication()) {
            abort(403, 'Two-factor authentication is already confirmed.');
        }

        parent::__invoke($user, $force);
    }
}
