<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider as TwoFactorAuthenticationProviderContract;
use PragmaRX\Google2FA\Google2FA;

class AtomicTwoFactorAuthenticationProvider implements TwoFactorAuthenticationProviderContract
{
    public function __construct(
        protected Google2FA $engine,
        protected ?Repository $cache = null,
    ) {}

    public function generateSecretKey(int $secretLength = 16): string
    {
        return $this->engine->generateSecretKey($secretLength);
    }

    public function qrCodeUrl($companyName, $companyEmail, $secret): string
    {
        return $this->engine->getQRCodeUrl($companyName, $companyEmail, $secret);
    }

    public function verify($secret, $code): bool
    {
        $window = $this->resolvedWindow();
        $key = 'fortify.2fa_timestep.'.hash_hmac('sha256', (string) $secret, (string) config('app.key'));
        $lastTimestep = (int) (rescue(fn () => optional($this->cache)->get($key)) ?? 0);

        $timestamp = $this->engine->verifyKeyNewer(
            (string) $secret,
            (string) $code,
            $lastTimestep,
            $window,
            $this->currentTimestep(),
        );

        if ($timestamp === false || ! is_int($timestamp)) {
            return false;
        }

        rescue(fn () => optional($this->cache)->put(
            $key,
            $timestamp,
            ($window * 2 + 1) * $this->engine->getKeyRegeneration(),
        ));

        return true;
    }

    public function verifyAndConsume(User $user, string $secret, string $code): bool
    {
        if ($secret === '' || $code === '') {
            return false;
        }

        $window = $this->resolvedWindow();
        $currentTimestep = $this->currentTimestep();

        $consumedTimestep = DB::transaction(function () use ($user, $secret, $code, $window, $currentTimestep): ?int {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lastTimestep = $lockedUser->two_factor_last_timestep !== null
                ? (int) $lockedUser->two_factor_last_timestep
                : 0;

            $timestamp = $this->engine->verifyKeyNewer(
                $secret,
                $code,
                $lastTimestep,
                $window,
                $currentTimestep,
            );

            if ($timestamp === false || ! is_int($timestamp)) {
                return null;
            }

            if ($lockedUser->two_factor_last_timestep !== null && $timestamp <= (int) $lockedUser->two_factor_last_timestep) {
                return null;
            }

            $lockedUser->forceFill([
                'two_factor_last_timestep' => $timestamp,
            ])->save();

            return $timestamp;
        });

        if ($consumedTimestep === null) {
            return false;
        }

        $user->forceFill([
            'two_factor_last_timestep' => $consumedTimestep,
        ])->syncOriginalAttribute('two_factor_last_timestep');

        return true;
    }

    private function resolvedWindow(): int
    {
        $customWindow = config('fortify-options.two-factor-authentication.window');

        if (is_int($customWindow)) {
            $this->engine->setWindow($customWindow);

            return $customWindow;
        }

        return (int) $this->engine->getWindow();
    }

    private function currentTimestep(): int
    {
        return intdiv(now()->getTimestamp(), (int) $this->engine->getKeyRegeneration());
    }
}
