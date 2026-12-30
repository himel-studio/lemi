<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
            'password' => ['bail', 'required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ], [
            'current_password.current_password' => 'The provided password does not match your current password.',
        ])->validate();

        $hashedPassword = Hash::make($input['password']);

        $lockedUser = DB::transaction(function () use ($user, $hashedPassword): User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'password' => $hashedPassword,
                'password_version' => (int) $locked->password_version + 1,
                'auth_version' => (int) $locked->auth_version + 1,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                ->where(function ($query) use ($locked): void {
                    $query->where('user_id', $locked->getKey())
                        ->orWhereRaw('LOWER(email) = ?', [Str::lower($locked->email)]);
                })
                ->delete();

            return $locked;
        });

        if (request()->hasSession()) {
            request()->session()->regenerate(true);
            request()->session()->forget(['auth.password_confirmed_at', 'auth.password_confirmed_version']);

            $guard = Auth::guard('web');
            $passwordHash = $lockedUser->getAuthPassword();

            if (method_exists($guard, 'hashPasswordForCookie')) {
                $passwordHash = $guard->hashPasswordForCookie($passwordHash);
            }

            request()->session()->put('password_hash_web', $passwordHash);

            $this->sessions->revokeOthers($lockedUser, request()->session()->getId());

            request()->session()->put('auth.session_version', (int) $lockedUser->auth_version);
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
