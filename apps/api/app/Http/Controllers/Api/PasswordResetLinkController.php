<?php

namespace App\Http\Controllers\Api;

use App\Jobs\SendPasswordResetLinkJob;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController as FortifyPasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

class PasswordResetLinkController extends FortifyPasswordResetLinkController
{
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        $email = Str::lower(trim((string) $request->input(Fortify::email())));

        SendPasswordResetLinkJob::dispatch($email);

        return app(SuccessfulPasswordResetLinkRequestResponse::class, [
            'status' => 'If an active account exists for that email address, a password reset link has been sent.',
        ]);
    }
}
