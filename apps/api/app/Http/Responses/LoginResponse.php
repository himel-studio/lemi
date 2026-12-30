<?php

namespace App\Http\Responses;

use App\Http\Resources\UserResource;
use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User && $request->hasSession()) {
            $request->session()->put('auth.session_version', (int) $user->auth_version);
            $request->session()->put('auth.two_factor_verified', false);
        }

        return (new UserResource($user))
            ->response()
            ->setStatusCode(200);
    }
}
