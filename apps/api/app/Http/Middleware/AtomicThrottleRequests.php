<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

class AtomicThrottleRequests extends ThrottleRequests
{
    protected function handleRequest($request, Closure $next, array $limits)
    {
        $keys = array_values(array_unique(array_map(
            static fn (object $limit): string => (string) $limit->key,
            $limits,
        )));

        sort($keys);

        $this->withLocks($keys, function () use ($request, $limits): void {
            foreach ($limits as $limit) {
                if ($this->limiter->tooManyAttempts($limit->key, $limit->maxAttempts)) {
                    throw $this->buildException($request, $limit->key, $limit->maxAttempts, $limit->responseCallback);
                }
            }

            foreach ($limits as $limit) {
                if (! $limit->afterCallback) {
                    $this->limiter->hit($limit->key, $limit->decaySeconds);
                }
            }
        });

        $response = $next($request);

        foreach ($limits as $limit) {
            if ($limit->afterCallback && ($limit->afterCallback)($response)) {
                $this->limiter->hit($limit->key, $limit->decaySeconds);
            }

            $response = $this->addHeaders(
                $response,
                $limit->maxAttempts,
                $this->calculateRemainingAttempts($limit->key, $limit->maxAttempts),
            );
        }

        return $response;
    }

    private function withLocks(array $keys, Closure $callback): mixed
    {
        if ($keys === [] || ! Cache::getStore() instanceof LockProvider) {
            return $callback();
        }

        $key = array_shift($keys);

        return Cache::lock('throttle-lock:'.$key, 5)->block(5, function () use ($keys, $callback): mixed {
            return $this->withLocks($keys, $callback);
        });
    }
}
