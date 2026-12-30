<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(
        private readonly SessionManager $sessions,
    ) {}

    public function reset(User $user, array $input): void
    {
        if (! $user->is_active) {
            DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                ->whereRaw('LOWER(email) = ?', [Str::lower($user->email)])
                ->delete();

            throw ValidationException::withMessages([
                'email' => ['This password reset token is invalid or has expired.'],
            ]);
        }

        Validator::make($input, [
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $this->sessions->revokeAllForUser($user);
    }
}
