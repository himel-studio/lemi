<?php

namespace App\Actions\Fortify;

use App\Auth\AtomicTwoFactorAuthenticationProvider;
use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication as FortifyConfirmTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Fortify;

class ConfirmTwoFactorAuthentication extends FortifyConfirmTwoFactorAuthentication
{
    public function __construct(
        TwoFactorAuthenticationProvider $provider,
        private readonly SessionManager $sessions,
    ) {
        parent::__construct($provider);
    }

    public function __invoke($user, $code)
    {
        if (! $user instanceof User) {
            parent::__invoke($user, $code);

            return;
        }

        $lockedUser = DB::transaction(function () use ($user, $code): User {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isValid = false;

            if (! empty($locked->two_factor_secret) && ! empty($code)) {
                $secret = Fortify::currentEncrypter()->decrypt($locked->two_factor_secret);

                $isValid = $this->provider instanceof AtomicTwoFactorAuthenticationProvider
                    ? $this->provider->verifyAndConsume($locked, $secret, (string) $code)
                    : $this->provider->verify($secret, (string) $code);
            }

            if (! $isValid) {
                throw ValidationException::withMessages([
                    'code' => [__('The provided two factor authentication code was invalid.')],
                ])->errorBag('confirmTwoFactorAuthentication');
            }

            $locked->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_version' => (int) $locked->two_factor_version + 1,
                'auth_version' => (int) $locked->auth_version + 1,
            ])->save();

            return $locked;
        });

        if (request()->hasSession()) {
            $this->sessions->revokeOthers($lockedUser, request()->session()->getId());

            request()->session()->put('auth.session_version', (int) $lockedUser->auth_version);
            request()->session()->put('auth.two_factor_verified', [
                'user_id' => $lockedUser->getKey(),
                'version' => (int) $lockedUser->two_factor_version,
            ]);
        }

        $user->forceFill([
            'two_factor_confirmed_at' => $lockedUser->two_factor_confirmed_at,
            'two_factor_version' => $lockedUser->two_factor_version,
            'two_factor_last_timestep' => $lockedUser->two_factor_last_timestep,
            'auth_version' => $lockedUser->auth_version,
            'remember_token' => $lockedUser->remember_token,
        ])->syncOriginalAttributes([
            'two_factor_confirmed_at',
            'two_factor_version',
            'two_factor_last_timestep',
            'auth_version',
            'remember_token',
        ]);

        TwoFactorAuthenticationConfirmed::dispatch($lockedUser);
    }
}
