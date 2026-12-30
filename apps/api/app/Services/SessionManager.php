<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionManager
{
    public function listForUser(User $user, ?string $currentSessionId = null): Collection
    {
        return DB::table($this->table())
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn (object $session): array => [
                'id' => (string) $session->id,
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'device' => $this->parseDevice($session->user_agent),
                'last_activity' => CarbonImmutable::createFromTimestamp((int) $session->last_activity, 'UTC')->toJSON(),
                'is_current' => $currentSessionId !== null && hash_equals($currentSessionId, (string) $session->id),
            ]);
    }

    public function revokeOne(User $user, string $sessionId): bool
    {
        return DB::table($this->table())
            ->where('user_id', $user->getKey())
            ->where('id', $sessionId)
            ->delete() > 0;
    }

    public function revokeOthers(User $user, string $currentSessionId): int
    {
        $deleted = DB::table($this->table())
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->delete();

        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        return $deleted;
    }

    public function revokeAllForUser(User $user): int
    {
        $deleted = DB::table($this->table())
            ->where('user_id', $user->getKey())
            ->delete();

        $user->tokens()->delete();

        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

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

    private function table(): string
    {
        return (string) config('session.table', 'sessions');
    }
}
