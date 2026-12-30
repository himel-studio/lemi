<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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

        return $next($request);
    }
}
