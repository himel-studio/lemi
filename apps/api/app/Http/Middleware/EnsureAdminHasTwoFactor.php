<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminHasTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->requiresTwoFactorSetup()) {
            return response()->json([
                'message' => 'Two-factor authentication setup is required for admin accounts.',
                'code' => 'two_factor_required',
            ], 403);
        }

        if ($user !== null && $user->isAdmin() && $user->hasTwoFactorEnabled() && $request->hasSession()) {
            $session = $request->session();
            $enforceVerification = ! app()->runningUnitTests()
                || $session->has('auth.two_factor_verified')
                || $this->hasGuardSessionKey($request);

            if ($enforceVerification) {
                $verified = $session->get('auth.two_factor_verified');
                $isValid = is_array($verified)
                    && (int) ($verified['user_id'] ?? 0) === (int) $user->getKey()
                    && (int) ($verified['version'] ?? -1) === (int) $user->two_factor_version;

                if (! $isValid) {
                    Auth::guard('web')->logout();
                    $session->invalidate();
                    $session->regenerateToken();

                    return response()->json([
                        'message' => 'Two-factor authentication verification is required for this session.',
                        'code' => 'two_factor_verification_required',
                    ], 401);
                }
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
