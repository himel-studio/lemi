<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('updating password validates current password hashes with argon2id and revokes other sessions', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create([
        'email' => 'updater@example.com',
        'password' => 'OldPassword123!',
        'remember_token' => 'initial-remember-token',
    ]);

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'OldPassword123!',
        ])
        ->assertOk();

    $currentSessionId = DB::table('sessions')
        ->where('user_id', $user->id)
        ->value('id');

    expect($currentSessionId)->toBeString()->not->toBeEmpty();

    DB::table('sessions')->insert([
        'id' => 'other-session-1',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.2',
        'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1',
        'payload' => base64_encode('other'),
        'last_activity' => now()->subMinute()->timestamp,
    ]);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->putJson('/api/user/password', [
            'current_password' => 'WrongPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->putJson('/api/user/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Password updated successfully.');

    $user->refresh();

    expect($user->password)->toStartWith('$argon2id$')
        ->and(Hash::check('NewPassword1234!', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('initial-remember-token');

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())
        ->toBe([$currentSessionId]);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

test('forgot password sends frontend link for active user and stays silent for inactive and unknown emails', function () {
    Notification::fake();

    $active = User::factory()->create([
        'email' => 'active-reset@example.com',
    ]);

    $inactive = User::factory()->inactive()->create([
        'email' => 'inactive-reset@example.com',
    ]);

    $this->postJson('/api/forgot-password', [
        'email' => $active->email,
    ])
        ->assertOk()
        ->assertJsonStructure(['message']);

    Notification::assertSentTo($active, ResetPassword::class, function (ResetPassword $notification) use ($active): bool {
        $mail = $notification->toMail($active);

        return str_starts_with($mail->actionUrl, config('app.frontend_url').'/reset-password?token=')
            && str_contains($mail->actionUrl, 'email='.urlencode($active->email));
    });

    $this->postJson('/api/forgot-password', [
        'email' => $inactive->email,
    ])
        ->assertOk()
        ->assertJsonStructure(['message']);

    Notification::assertNotSentTo($inactive, ResetPassword::class);
    expect(DB::table('password_reset_tokens')->where('email', $inactive->email)->exists())->toBeFalse();

    $this->postJson('/api/forgot-password', [
        'email' => 'nobody@example.com',
    ])
        ->assertOk()
        ->assertJsonStructure(['message']);

    Notification::assertCount(1);
});

test('reset password updates password rotates remember token and revokes all sessions', function () {
    $user = User::factory()->create([
        'email' => 'resetter@example.com',
        'password' => 'OldPassword123!',
        'remember_token' => 'original-remember-token',
    ]);

    DB::table('sessions')->insert([
        [
            'id' => 'sess-a',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Chrome',
            'payload' => base64_encode('a'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'sess-b',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.2',
            'user_agent' => 'Firefox',
            'payload' => base64_encode('b'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $token = Password::broker()->createToken($user);

    $this->postJson('/api/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'ResetPassword1234!',
        'password_confirmation' => 'ResetPassword1234!',
    ])
        ->assertOk()
        ->assertJsonStructure(['message']);

    $user->refresh();

    expect($user->password)->toStartWith('$argon2id$')
        ->and(Hash::check('ResetPassword1234!', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('original-remember-token')
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

test('forgot password enforces rate limit', function () {
    Notification::fake();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/forgot-password', [
            'email' => 'rate-limited@example.com',
        ])->assertOk();
    }

    $this->postJson('/api/forgot-password', [
        'email' => 'rate-limited@example.com',
    ])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');
});

test('reset password rejects deactivated user with preexisting token and returns generic error', function () {
    $user = User::factory()->create([
        'email' => 'deactivated-reset@example.com',
        'password' => 'OldPassword123!',
    ]);

    $token = Password::broker()->createToken($user);

    $user->forceFill([
        'is_active' => false,
        'deactivated_at' => now(),
    ])->save();

    $this->postJson('/api/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'NewPassword1234!',
        'password_confirmation' => 'NewPassword1234!',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'This password reset token is invalid or has expired.');

    expect(Hash::check('OldPassword123!', $user->refresh()->password))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
});

test('reset password returns identical generic error for unknown email and invalid token', function () {
    $user = User::factory()->create([
        'email' => 'known-reset@example.com',
    ]);

    $unknownResponse = $this->postJson('/api/reset-password', [
        'token' => 'invalid-token',
        'email' => 'missing-reset@example.com',
        'password' => 'NewPassword1234!',
        'password_confirmation' => 'NewPassword1234!',
    ])->assertUnprocessable();

    $invalidTokenResponse = $this->postJson('/api/reset-password', [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'NewPassword1234!',
        'password_confirmation' => 'NewPassword1234!',
    ])->assertUnprocessable();

    expect($unknownResponse->json('errors.email.0'))
        ->toBe('This password reset token is invalid or has expired.')
        ->and($invalidTokenResponse->json('errors.email.0'))
        ->toBe($unknownResponse->json('errors.email.0'));
});

test('admin without two factor cannot update password until two factor is enabled', function () {
    $admin = User::factory()->admin()->create([
        'password' => 'OldPassword123!',
    ]);

    $this->actingAs($admin, 'web')
        ->putJson('/api/user/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');
});

test('forgot password enforces per ip rate limit across distinct emails', function () {
    Notification::fake();

    for ($i = 1; $i <= 10; $i++) {
        $this->postJson('/api/forgot-password', [
            'email' => "spray-{$i}@example.com",
        ])->assertOk();
    }

    $this->postJson('/api/forgot-password', [
        'email' => 'spray-11@example.com',
    ])->assertTooManyRequests();
});
