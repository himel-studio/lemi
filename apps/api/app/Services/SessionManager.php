<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SessionManager
{
    public function assertSupportedDriver(): void
    {
        $driver = (string) config('session.driver');

        if ($driver === 'database') {
            return;
        }

        if ($driver === 'array' && app()->runningUnitTests()) {
            return;
        }

        throw new RuntimeException("Unsupported session driver [{$driver}]. Only the database session driver is supported.");
    }

    public function opaqueReference(User $user, string $rawSessionId): string
    {
        return hash_hmac('sha256', $user->getKey().'|'.$rawSessionId, (string) config('app.key'));
    }

    public function listForUser(User $user, ?string $currentSessionId = null, int $limit = 50): Collection
    {
        $this->assertSupportedDriver();

        $boundedLimit = min(max($limit, 1), 100);

        return DB::connection($this->connection())
            ->table($this->table())
            ->select(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit($boundedLimit)
            ->get()
            ->map(fn (object $session): array => [
                'id' => $this->opaqueReference($user, (string) $session->id),
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'device' => $this->parseDevice($session->user_agent),
                'last_activity' => CarbonImmutable::createFromTimestamp((int) $session->last_activity, 'UTC')->toJSON(),
                'is_current' => $currentSessionId !== null && hash_equals($currentSessionId, (string) $session->id),
            ]);
    }

    public function resolveSessionId(User $user, string $sessionReference): ?string
    {
        $this->assertSupportedDriver();

        $sessionIds = DB::connection($this->connection())
            ->table($this->table())
            ->where('user_id', $user->getKey())
            ->pluck('id');

        foreach ($sessionIds as $rawSessionId) {
            $rawId = (string) $rawSessionId;

            if (hash_equals($this->opaqueReference($user, $rawId), $sessionReference)) {
                return $rawId;
            }
        }

        return null;
    }

    public function revokeOne(User $user, string $sessionReference): ?string
    {
        $this->assertSupportedDriver();

        $rawSessionId = $this->resolveSessionId($user, $sessionReference);

        if ($rawSessionId === null) {
            return null;
        }

        $deleted = DB::connection($this->connection())
            ->table($this->table())
            ->where('user_id', $user->getKey())
            ->where('id', $rawSessionId)
            ->delete();

        if ($deleted <= 0) {
            return null;
        }

        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        return $rawSessionId;
    }

    public function revokeOthers(User $user, string $currentSessionId): int
    {
        $this->assertSupportedDriver();

        [$deleted, $newAuthVersion, $newRememberToken] = DB::transaction(function () use ($user, $currentSessionId): array {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $deletedCount = DB::connection($this->connection())
                ->table($this->table())
                ->where('user_id', $lockedUser->getKey())
                ->where('id', '!=', $currentSessionId)
                ->delete();

            $nextVersion = (int) $lockedUser->auth_version + 1;
            $rememberToken = Str::random(60);

            $lockedUser->forceFill([
                'auth_version' => $nextVersion,
                'remember_token' => $rememberToken,
            ])->save();

            return [$deletedCount, $nextVersion, $rememberToken];
        });

        $user->forceFill([
            'auth_version' => $newAuthVersion,
            'remember_token' => $newRememberToken,
        ])->syncOriginalAttributes(['auth_version', 'remember_token']);

        if (request()->hasSession()) {
            request()->session()->put('auth.session_version', $newAuthVersion);
        }

        return $deleted;
    }

    public function revokeAllForUser(User $user): int
    {
        $this->assertSupportedDriver();

        [$deleted, $newAuthVersion, $newRememberToken] = DB::transaction(function () use ($user): array {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $deletedCount = DB::connection($this->connection())
                ->table($this->table())
                ->where('user_id', $lockedUser->getKey())
                ->delete();

            $lockedUser->tokens()->delete();

            $nextVersion = (int) $lockedUser->auth_version + 1;
            $rememberToken = Str::random(60);

            $lockedUser->forceFill([
                'auth_version' => $nextVersion,
                'remember_token' => $rememberToken,
            ])->save();

            return [$deletedCount, $nextVersion, $rememberToken];
        });

        $user->forceFill([
            'auth_version' => $newAuthVersion,
            'remember_token' => $newRememberToken,
        ])->syncOriginalAttributes(['auth_version', 'remember_token']);

        return $deleted;
    }

    public function parseDevice(?string $userAgent): string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return 'Unknown device';
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') || str_contains($userAgent, 'Edge/') => 'Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Chrome/') || str_contains($userAgent, 'CriOS') => 'Chrome',
            str_contains($userAgent, 'Firefox/') || str_contains($userAgent, 'FxiOS') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => null,
        };

        $platform = match (true) {
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        if ($browser !== null && $platform !== null) {
            return "{$browser} on {$platform}";
        }

        return $browser ?? $platform ?? 'Unknown device';
    }

    private function connection(): ?string
    {
        $connection = config('session.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    private function table(): string
    {
        return (string) config('session.table', 'sessions');
    }
}
