<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        Validator::make($input, [
            'password' => ['bail', 'required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ])->validate();

        $hashedPassword = Hash::make($input['password']);

        $lockedUser = DB::transaction(function () use ($user, $hashedPassword): ?User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->is_active) {
                DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                    ->where(function ($query) use ($locked): void {
                        $query->where('user_id', $locked->getKey())
                            ->orWhereRaw('LOWER(email) = ?', [Str::lower($locked->email)]);
                    })
                    ->delete();

                return null;
            }

            $locked->forceFill([
                'password' => $hashedPassword,
                'password_version' => (int) $locked->password_version + 1,
                'auth_version' => (int) $locked->auth_version + 1,
                'remember_token' => Str::random(60),
            ])->save();

            $this->sessions->revokeAllForUser($locked);

            return $locked;
        });

        if ($lockedUser === null) {
            throw ValidationException::withMessages([
                'email' => ['This password reset token is invalid or has expired.'],
            ]);
        }

        $user->forceFill([
            'password' => $lockedUser->password,
            'password_version' => $lockedUser->password_version,
            'auth_version' => $lockedUser->auth_version,
            'remember_token' => $lockedUser->remember_token,
        ])->syncOriginalAttributes([
            'password',
            'password_version',
            'auth_version',
            'remember_token',
        ]);
    }
}
