<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController as FortifyPasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

class PasswordResetLinkController extends FortifyPasswordResetLinkController
{
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        $email = Str::lower(trim((string) $request->input(Fortify::email())));

        (new Timebox)->call(function () use ($email): void {
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($user !== null && $user->is_active) {
                $this->broker()->sendResetLink([
                    Fortify::email() => $user->email,
                ]);
            }
        }, (int) config('auth.timebox_duration', 200000));

        return app(SuccessfulPasswordResetLinkRequestResponse::class, [
            'status' => 'If an active account exists for that email address, a password reset link has been sent.',
        ]);
    }
}
