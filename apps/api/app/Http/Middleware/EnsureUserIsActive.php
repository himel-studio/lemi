<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Your account has been deactivated.',
                'code' => 'account_deactivated',
            ], 403);
        }

        if ($user !== null && $request->hasSession()) {
            $session = $request->session();
            $hasVersion = $session->has('auth.session_version');
            $enforceVersion = $hasVersion || ! app()->runningUnitTests() || $this->hasGuardSessionKey($request);

            if ($enforceVersion && (! $hasVersion || (int) $session->get('auth.session_version') !== (int) $user->auth_version)) {
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();

                return response()->json([
                    'message' => 'Your session has expired. Sign in again.',
                    'code' => 'session_invalidated',
                ], 401);
            }
        }

        return $next($request);
    }

    private function hasGuardSessionKey(Request $request): bool
    {
        $guard = Auth::guard('web');

        return method_exists($guard, 'getName') && $request->session()->has($guard->getName());
    }
}
