<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;

class FailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    public function __construct(
        protected string $status,
    ) {}

    public function toResponse($request)
    {
        throw ValidationException::withMessages([
            'email' => ['This password reset token is invalid or has expired.'],
        ]);
    }
}
