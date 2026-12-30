<?php

namespace App\Jobs;

use App\Models\User;
use App\Support\SecurityConfigValidator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

class SendPasswordResetLinkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $email,
    ) {}

    public function handle(): void
    {
        $normalizedEmail = Str::lower(trim($this->email));

        if ($normalizedEmail === '') {
            return;
        }

        DB::transaction(function () use ($normalizedEmail): void {
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if ($user === null || ! $user->is_active) {
                return;
            }

            SecurityConfigValidator::frontendUrl();

            Password::broker(config('fortify.passwords'))->sendResetLink([
                Fortify::email() => $user->email,
            ]);
        });
    }
}
