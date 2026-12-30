<?php

namespace App\Http\Controllers\Api;

use App\Auth\VersionedPasswordTokenRepository;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\NewPasswordController as FortifyNewPasswordController;

class NewPasswordController extends FortifyNewPasswordController
{
    public function store(Request $request): Responsable
    {
        if (config('fortify.lowercase_usernames') && $request->has(Fortify::email())) {
            $request->merge([
                Fortify::email() => Str::lower(trim((string) $request->input(Fortify::email()))),
            ]);
        }

        $request->validate([
            'token' => ['required', 'string'],
            Fortify::email() => ['required', 'email'],
            'password' => ['bail', 'required', 'string', 'max:128', PasswordRule::defaults(), 'confirmed'],
        ]);

        $email = Str::lower(trim((string) $request->input(Fortify::email())));
        $token = (string) $request->input('token');
        $repository = $this->broker()->getRepository();

        $resetUser = DB::transaction(function () use ($email, $token, $request, $repository): ?User {
            $lockedUser = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($lockedUser === null) {
                return null;
            }

            if (! $lockedUser->is_active) {
                $repository->delete($lockedUser);

                return null;
            }

            $tokenValid = $repository instanceof VersionedPasswordTokenRepository
                ? $repository->existsForUpdate($lockedUser, $token)
                : $repository->exists($lockedUser, $token);

            if (! $tokenValid) {
                return null;
            }

            app(ResetsUserPasswords::class)->reset($lockedUser, $request->all());

            $repository->delete($lockedUser);

            return $lockedUser;
        });

        if ($resetUser === null) {
            return app(FailedPasswordResetResponse::class, [
                'status' => Password::INVALID_TOKEN,
            ]);
        }

        event(new PasswordReset($resetUser));

        return app(PasswordResetResponse::class, [
            'status' => Password::PASSWORD_RESET,
        ]);
    }
}
