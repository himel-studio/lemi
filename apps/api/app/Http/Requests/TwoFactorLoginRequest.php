<?php

namespace App\Http\Requests;

use App\Auth\AtomicTwoFactorAuthenticationProvider;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest as FortifyTwoFactorLoginRequest;

class TwoFactorLoginRequest extends FortifyTwoFactorLoginRequest
{
    private const MAX_CHALLENGE_ATTEMPTS = 5;

    private bool $failureRecorded = false;

    public function hasChallengedUser()
    {
        if ($this->challengedUser) {
            return true;
        }

        if (! $this->hasSession() || ! $this->session()->has('login.id')) {
            return false;
        }

        $model = app(StatefulGuard::class)->getProvider()->getModel();
        $user = $model::find($this->session()->get('login.id'));

        if (! $user instanceof User || ! $user->is_active) {
            return false;
        }

        return $this->hasValidChallengeBinding($user);
    }

    public function challengedUser()
    {
        if ($this->challengedUser) {
            return $this->challengedUser;
        }

        if (! $this->hasSession() || ! $this->session()->has('login.id')) {
            $this->retireChallenge();

            throw ValidationException::withMessages([
                $this->challengeErrorKey() => [$this->invalidChallengeMessage()],
            ]);
        }

        $model = app(StatefulGuard::class)->getProvider()->getModel();
        $user = $model::find($this->session()->get('login.id'));

        if (! $user) {
            $this->retireChallenge();

            throw ValidationException::withMessages([
                $this->challengeErrorKey() => [$this->invalidChallengeMessage()],
            ]);
        }

        if ($user instanceof User && ! $user->is_active) {
            $this->retireChallenge();

            throw ValidationException::withMessages([
                'code' => ['Your account has been deactivated.'],
            ]);
        }

        if ($user instanceof User && ! $this->hasValidChallengeBinding($user)) {
            $this->retireChallenge();

            throw ValidationException::withMessages([
                $this->challengeErrorKey() => [$this->invalidChallengeMessage()],
            ]);
        }

        return $this->challengedUser = $user;
    }

    public function hasValidCode()
    {
        $user = $this->challengedUser();

        if (filled($this->recovery_code) || ! filled($this->code) || ! $user instanceof User || empty($user->two_factor_secret)) {
            $this->recordFailedAttempt();

            return false;
        }

        $provider = app(TwoFactorAuthenticationProvider::class);
        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

        $valid = $provider instanceof AtomicTwoFactorAuthenticationProvider
            ? $provider->verifyAndConsume($user, $secret, (string) $this->code)
            : $provider->verify($secret, (string) $this->code);

        if ($valid) {
            $this->clearChallengeMetadata();

            return true;
        }

        $this->recordFailedAttempt();

        return false;
    }

    public function validRecoveryCode()
    {
        if (! filled($this->recovery_code)) {
            return null;
        }

        $user = $this->challengedUser();

        if (! $user instanceof User) {
            return parent::validRecoveryCode();
        }

        if (! $user->consumeRecoveryCode((string) $this->recovery_code)) {
            return null;
        }

        $this->clearChallengeMetadata();

        return (string) $this->recovery_code;
    }

    private function hasValidChallengeBinding(User $user): bool
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return false;
        }

        $expiresAt = $this->session()->get('login.expires_at');
        $authVersion = $this->session()->get('login.auth_version');
        $passwordVersion = $this->session()->get('login.password_version');
        $attempts = (int) $this->session()->get('login.attempts', 0);

        if ($expiresAt === null || now()->unix() > (int) $expiresAt) {
            return false;
        }

        if ($authVersion === null || (int) $authVersion !== (int) $user->auth_version) {
            return false;
        }

        if ($passwordVersion === null || (int) $passwordVersion !== (int) $user->password_version) {
            return false;
        }

        return $attempts < self::MAX_CHALLENGE_ATTEMPTS;
    }

    private function recordFailedAttempt(): void
    {
        if ($this->failureRecorded || ! $this->hasSession()) {
            return;
        }

        $this->failureRecorded = true;
        $attempts = (int) $this->session()->get('login.attempts', 0) + 1;
        $this->session()->put('login.attempts', $attempts);

        if ($attempts >= self::MAX_CHALLENGE_ATTEMPTS) {
            $this->retireChallenge();
        }
    }

    private function clearChallengeMetadata(): void
    {
        if ($this->hasSession()) {
            $this->session()->forget([
                'login.id',
                'login.auth_version',
                'login.password_version',
                'login.expires_at',
                'login.attempts',
            ]);
        }
    }

    private function retireChallenge(): void
    {
        $this->challengedUser = null;

        if ($this->hasSession()) {
            $this->session()->forget([
                'login.id',
                'login.remember',
                'login.auth_version',
                'login.password_version',
                'login.expires_at',
                'login.attempts',
            ]);
            $this->session()->invalidate();
            $this->session()->regenerateToken();
        }
    }

    private function challengeErrorKey(): string
    {
        return $this->filled('recovery_code') ? 'recovery_code' : 'code';
    }

    private function invalidChallengeMessage(): string
    {
        return $this->filled('recovery_code')
            ? __('The provided two factor recovery code was invalid.')
            : __('The provided two factor authentication code was invalid.');
    }
}
