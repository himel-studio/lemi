<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\Passwords\TokenRepositoryInterface;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Contracts\Hashing\Hasher as HasherContract;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class VersionedPasswordTokenRepository implements TokenRepositoryInterface
{
    public function __construct(
        protected ConnectionInterface $connection,
        protected HasherContract $hasher,
        protected string $table,
        protected string $hashKey,
        protected int $expires = 3600,
        protected int $throttle = 60,
        protected int $maxActiveTokens = 3,
    ) {}

    public function create(CanResetPasswordContract $user): string
    {
        $email = Str::lower(trim($user->getEmailForPasswordReset()));

        return $this->connection->transaction(function () use ($user, $email): string {
            $userId = null;
            $passwordVersion = null;
            $authVersion = null;

            if ($user instanceof User) {
                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->first();

                $sourceUser = $lockedUser ?? $user;
                $userId = $sourceUser->getKey();
                $passwordVersion = (int) $sourceUser->password_version;
                $authVersion = (int) $sourceUser->auth_version;
            }

            $now = Carbon::now();
            $expiredBefore = $now->copy()->subSeconds($this->expires);

            $this->matchingUserQuery($userId, $email)
                ->where(function (Builder $query) use ($now, $expiredBefore): void {
                    $query->where(function (Builder $sub) use ($now): void {
                        $sub->whereNotNull('expires_at')->where('expires_at', '<=', $now);
                    })->orWhere(function (Builder $sub) use ($expiredBefore): void {
                        $sub->whereNull('expires_at')->where('created_at', '<=', $expiredBefore);
                    });
                })
                ->delete();

            if ($userId !== null) {
                $this->matchingUserQuery($userId, $email)
                    ->where(function (Builder $query) use ($passwordVersion, $authVersion): void {
                        $query->whereNull('password_version')
                            ->orWhere('password_version', '!=', $passwordVersion)
                            ->orWhereNull('auth_version')
                            ->orWhere('auth_version', '!=', $authVersion);
                    })
                    ->delete();
            }

            $activeIds = $this->matchingUserQuery($userId, $email)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            if (count($activeIds) >= $this->maxActiveTokens) {
                $overflow = count($activeIds) - $this->maxActiveTokens + 1;
                $idsToPrune = array_slice($activeIds, 0, $overflow);

                $this->getTable()->whereIn('id', $idsToPrune)->delete();
            }

            $token = $this->createNewToken();

            $this->getTable()->insert([
                'email' => $email,
                'user_id' => $userId,
                'password_version' => $passwordVersion,
                'auth_version' => $authVersion,
                'token' => $this->hasher->make($token),
                'created_at' => $now,
                'expires_at' => $now->copy()->addSeconds($this->expires),
            ]);

            return $token;
        });
    }

    public function exists(CanResetPasswordContract $user, $token): bool
    {
        return $this->hasMatchingToken($user, (string) $token, false);
    }

    public function existsForUpdate(User $user, string $token): bool
    {
        return $this->hasMatchingToken($user, $token, true);
    }

    public function recentlyCreatedToken(CanResetPasswordContract $user): bool
    {
        if ($this->throttle <= 0) {
            return false;
        }

        $email = Str::lower(trim($user->getEmailForPasswordReset()));
        $userId = $user instanceof User ? $user->getKey() : null;

        $createdAt = $this->matchingUserQuery($userId, $email)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('created_at');

        if ($createdAt === null) {
            return false;
        }

        return Carbon::parse($createdAt)->addSeconds($this->throttle)->isFuture();
    }

    public function delete(CanResetPasswordContract $user): void
    {
        $email = Str::lower(trim($user->getEmailForPasswordReset()));
        $userId = $user instanceof User ? $user->getKey() : null;

        $this->matchingUserQuery($userId, $email)->delete();
    }

    public function deleteExpired(): void
    {
        $now = Carbon::now();
        $expiredBefore = $now->copy()->subSeconds($this->expires);

        $this->getTable()
            ->where(function (Builder $query) use ($now, $expiredBefore): void {
                $query->where(function (Builder $sub) use ($now): void {
                    $sub->whereNotNull('expires_at')->where('expires_at', '<=', $now);
                })->orWhere(function (Builder $sub) use ($expiredBefore): void {
                    $sub->whereNull('expires_at')->where('created_at', '<=', $expiredBefore);
                });
            })
            ->delete();
    }

    public function createNewToken(): string
    {
        return hash_hmac('sha256', Str::random(40), $this->hashKey);
    }

    public function getConnection(): ConnectionInterface
    {
        return $this->connection;
    }

    public function getHasher(): HasherContract
    {
        return $this->hasher;
    }

    private function hasMatchingToken(CanResetPasswordContract $user, string $token, bool $forUpdate): bool
    {
        $email = Str::lower(trim($user->getEmailForPasswordReset()));
        $now = Carbon::now();
        $expiredBefore = $now->copy()->subSeconds($this->expires);

        $query = $this->getTable()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where(function (Builder $sub) use ($now, $expiredBefore): void {
                $sub->where(function (Builder $q) use ($now): void {
                    $q->whereNotNull('expires_at')->where('expires_at', '>', $now);
                })->orWhere(function (Builder $q) use ($expiredBefore): void {
                    $q->whereNull('expires_at')->where('created_at', '>', $expiredBefore);
                });
            });

        if ($user instanceof User) {
            $query->where('user_id', $user->getKey())
                ->where('password_version', (int) $user->password_version)
                ->where('auth_version', (int) $user->auth_version);
        }

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $records = $query->get(['token']);

        foreach ($records as $record) {
            if ($this->hasher->check($token, (string) $record->token)) {
                return true;
            }
        }

        return false;
    }

    private function matchingUserQuery(?int $userId, string $email): Builder
    {
        return $this->getTable()->where(function (Builder $query) use ($userId, $email): void {
            if ($userId !== null) {
                $query->where('user_id', $userId)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);

                return;
            }

            $query->whereRaw('LOWER(email) = ?', [$email]);
        });
    }

    protected function getTable(): Builder
    {
        return $this->connection->table($this->table);
    }
}
