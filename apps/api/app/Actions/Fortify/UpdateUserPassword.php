<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(
        private readonly SessionManager $sessions,
    ) {}

    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [
            'current_password.current_password' => 'The provided password does not match your current password.',
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
            'remember_token' => Str::random(60),
        ])->save();

        if (request()->hasSession()) {
            $guard = Auth::guard('web');
            $passwordHash = $user->getAuthPassword();

            if (method_exists($guard, 'hashPasswordForCookie')) {
                $passwordHash = $guard->hashPasswordForCookie($passwordHash);
            }

            request()->session()->put('password_hash_web', $passwordHash);

            $this->sessions->revokeOthers($user, request()->session()->getId());
        }
    }
}
