<?php

namespace App\Http\Responses;

use App\Http\Resources\UserResource;
use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User && $request->hasSession()) {
            $request->session()->put('auth.session_version', (int) $user->auth_version);
            $request->session()->put('auth.two_factor_verified', [
                'user_id' => $user->getKey(),
                'version' => (int) $user->two_factor_version,
            ]);
        }

        return (new UserResource($user))
            ->response()
            ->setStatusCode(200);
    }
}
