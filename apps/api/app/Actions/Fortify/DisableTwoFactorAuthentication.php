<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;

class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    public function __invoke($user)
    {
        if ($user instanceof User && $user->isAdmin()) {
            abort(403, 'Admin accounts cannot disable two-factor authentication.');
        }

        parent::__invoke($user);
    }
}
