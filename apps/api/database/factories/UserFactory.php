<?php

namespace Database\Factories;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('Password1234!'),
            'remember_token' => Str::random(10),
            'role' => UserRole::User,
            'is_active' => true,
            'deactivated_at' => null,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Staff,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);
    }

    public function withTwoFactor(?string $secret = null, ?array $recoveryCodes = null): static
    {
        return $this->state(function (array $attributes) use ($secret, $recoveryCodes): array {
            $encrypter = Fortify::currentEncrypter();
            $rawSecret = $secret ?? app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
            $codes = $recoveryCodes ?? Collection::times(8, fn () => RecoveryCode::generate())->all();

            return [
                'two_factor_secret' => $encrypter->encrypt($rawSecret),
                'two_factor_recovery_codes' => $encrypter->encrypt(json_encode($codes)),
                'two_factor_confirmed_at' => now(),
            ];
        });
    }
}
