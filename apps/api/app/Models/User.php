<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = [
        'role' => 'user',
        'is_active' => true,
        'auth_version' => 1,
        'password_version' => 1,
        'two_factor_version' => 0,
        'recovery_codes_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'auth_version' => 'integer',
            'password_version' => 'integer',
            'two_factor_version' => 'integer',
            'two_factor_last_timestep' => 'integer',
            'recovery_codes_version' => 'integer',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value !== null ? Str::lower(trim($value)) : null,
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    public function isUser(): bool
    {
        return $this->role === UserRole::User;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->hasEnabledTwoFactorAuthentication();
    }

    public function requiresTwoFactorSetup(): bool
    {
        return $this->isAdmin() && ! $this->hasTwoFactorEnabled();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class, 'invited_by');
    }

    public function consumeRecoveryCode(string $recoveryCode): bool
    {
        $consumed = DB::transaction(function () use ($recoveryCode): ?array {
            $lockedUser = self::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->two_factor_recovery_codes === null) {
                return null;
            }

            $encrypter = Fortify::currentEncrypter();
            $codes = json_decode($encrypter->decrypt($lockedUser->two_factor_recovery_codes), true);

            if (! is_array($codes)) {
                return null;
            }

            $matchedIndex = null;

            foreach ($codes as $index => $storedCode) {
                if (is_string($storedCode) && hash_equals($storedCode, $recoveryCode)) {
                    $matchedIndex = $index;
                    break;
                }
            }

            if ($matchedIndex === null) {
                return null;
            }

            $codes[$matchedIndex] = Str::random(10).'-'.Str::random(10);
            $encryptedCodes = $encrypter->encrypt(json_encode(array_values($codes)));
            $nextVersion = (int) $lockedUser->recovery_codes_version + 1;

            $lockedUser->forceFill([
                'two_factor_recovery_codes' => $encryptedCodes,
                'recovery_codes_version' => $nextVersion,
            ])->save();

            return [$encryptedCodes, $nextVersion];
        });

        if ($consumed === null) {
            return false;
        }

        [$encryptedCodes, $nextVersion] = $consumed;

        $this->forceFill([
            'two_factor_recovery_codes' => $encryptedCodes,
            'recovery_codes_version' => $nextVersion,
        ])->syncOriginalAttributes(['two_factor_recovery_codes', 'recovery_codes_version']);

        RecoveryCodeReplaced::dispatch($this, $recoveryCode);

        return true;
    }

    public function replaceRecoveryCode($code): void
    {
        $this->consumeRecoveryCode((string) $code);
    }
}
