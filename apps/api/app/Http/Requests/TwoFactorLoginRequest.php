<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

class TwoFactorLoginRequest extends FortifyTwoFactorLoginRequest
{
    public function challengedUser()
    {
        $user = parent::challengedUser();

        if ($user instanceof User && ! $user->is_active) {
            $this->challengedUser = null;

            if ($this->hasSession()) {
                $this->session()->forget(['login.id', 'login.remember']);
                $this->session()->invalidate();
                $this->session()->regenerateToken();
            }

            throw ValidationException::withMessages([
                'code' => ['Your account has been deactivated.'],
            ]);
        }

        return $user;
    }
}
