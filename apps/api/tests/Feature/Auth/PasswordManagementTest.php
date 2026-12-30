<?php

use App\Auth\VersionedPasswordTokenRepository;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('updating password validates current password hashes with argon2id regenerates session and revokes other sessions', function () {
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

    $oldSessionId = DB::table('sessions')
        ->where('user_id', $user->id)
        ->value('id');

    expect($oldSessionId)->toBeString()->not->toBeEmpty();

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
        ->withCookie(config('session.cookie'), $oldSessionId)
        ->putJson('/api/user/password', [
            'current_password' => 'WrongPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $oldSessionId)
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
        ->and($user->remember_token)->not->toBe('initial-remember-token')
        ->and($user->password_version)->toBeGreaterThan(1)
        ->and($user->auth_version)->toBeGreaterThan(1);

    $remainingSessionIds = DB::table('sessions')
        ->where('user_id', $user->id)
        ->pluck('id')
        ->all();

    expect($remainingSessionIds)->toHaveCount(1)
        ->and($remainingSessionIds[0])->not->toBe($oldSessionId)
        ->and($remainingSessionIds)->not->toContain('other-session-1');

    $newSessionId = $remainingSessionIds[0];

    session()->flush();
    auth()->forgetGuards();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $oldSessionId)
        ->getJson('/api/user')
        ->assertUnauthorized();

    session()->flush();
    auth()->forgetGuards();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $newSessionId)
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

test('updating password deletes existing password reset tokens and invalidates prior reset links', function () {
    $user = User::factory()->create([
        'email' => 'invalidate-reset@example.com',
        'password' => 'OldPassword123!',
    ]);

    expect(Password::broker()->getRepository())->toBeInstanceOf(VersionedPasswordTokenRepository::class);

    $token = Password::broker()->createToken($user);

    expect(DB::table('password_reset_tokens')->where('user_id', $user->id)->count())->toBe(1);

    $this->actingAs($user, 'web')
        ->putJson('/api/user/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertOk();

    expect(DB::table('password_reset_tokens')->where('user_id', $user->id)->count())->toBe(0);

    $this->postJson('/api/logout')->assertNoContent();

    $this->postJson('/api/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'StolenReset1234!',
        'password_confirmation' => 'StolenReset1234!',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'This password reset token is invalid or has expired.');

    expect(Hash::check('NewPassword1234!', $user->refresh()->password))->toBeTrue();
});

test('updating password clears password confirmation state', function () {
    $user = User::factory()->create([
        'email' => 'clear-confirm@example.com',
        'password' => 'OldPassword123!',
    ]);

    $this->actingAs($user, 'web');

    $this->postJson('/api/user/confirm-password', [
        'password' => 'OldPassword123!',
    ])->assertCreated();

    session()->put('auth.password_confirmed_version', (int) $user->password_version);

    $this->getJson('/api/user/confirmed-password-status')
        ->assertOk()
        ->assertExactJson(['confirmed' => true]);

    $this->putJson('/api/user/password', [
        'current_password' => 'OldPassword123!',
        'password' => 'NewPassword1234!',
        'password_confirmation' => 'NewPassword1234!',
    ])->assertOk();

    expect(session()->has('auth.password_confirmed_version'))->toBeFalse();

    $this->getJson('/api/user/confirmed-password-status')
        ->assertOk()
        ->assertExactJson(['confirmed' => false]);

    $this->postJson('/api/user/two-factor-authentication')
        ->assertStatus(423);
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

test('unverified forgot password request preserves existing valid reset link', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'preserve-link@example.com',
        'password' => 'OldPassword123!',
    ]);

    $capturedTokens = [];

    $this->postJson('/api/forgot-password', [
        'email' => $user->email,
    ])->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$capturedTokens): bool {
        $capturedTokens[] = $notification->token;

        return true;
    });

    $this->travel(61)->seconds();

    $this->postJson('/api/forgot-password', [
        'email' => $user->email,
    ])->assertOk();

    Notification::assertSentToTimes($user, ResetPassword::class, 2);

    $allNotifications = Notification::sent($user, ResetPassword::class);
    $firstToken = $allNotifications[0]->token;
    $secondToken = $allNotifications[1]->token;

    expect($firstToken)->not->toBe($secondToken)
        ->and(DB::table('password_reset_tokens')->where('user_id', $user->id)->count())->toBe(2);

    $this->postJson('/api/reset-password', [
        'token' => $firstToken,
        'email' => $user->email,
        'password' => 'RecoveredPassword123!',
        'password_confirmation' => 'RecoveredPassword123!',
    ])->assertOk();

    expect(Hash::check('RecoveredPassword123!', $user->refresh()->password))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('user_id', $user->id)->count())->toBe(0);

    $this->postJson('/api/reset-password', [
        'token' => $secondToken,
        'email' => $user->email,
        'password' => 'SecondResetAttempt123!',
        'password_confirmation' => 'SecondResetAttempt123!',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'This password reset token is invalid or has expired.');
});

test('password reset request and redeem enforce separate rate limit budgets', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'separate-budget@example.com',
        'password' => 'OldPassword123!',
    ]);

    $token = Password::broker()->createToken($user);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/forgot-password', [
            'email' => $user->email,
        ])->assertOk();
    }

    $this->postJson('/api/forgot-password', [
        'email' => $user->email,
    ])->assertTooManyRequests();

    $this->postJson('/api/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'FreshResetPassword123!',
        'password_confirmation' => 'FreshResetPassword123!',
    ])->assertOk();

    expect(Hash::check('FreshResetPassword123!', $user->refresh()->password))->toBeTrue();
});

test('confirm password and update password share current password verification rate limit', function () {
    $user = User::factory()->create([
        'email' => 'shared-verify-budget@example.com',
        'password' => 'OldPassword123!',
    ]);

    $this->actingAs($user, 'web');

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->postJson('/api/user/confirm-password', [
            'password' => 'WrongPassword123!',
        ])->assertUnprocessable();
    }

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->putJson('/api/user/password', [
            'current_password' => 'WrongPassword123!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])->assertUnprocessable();
    }

    $this->putJson('/api/user/password', [
        'current_password' => 'OldPassword123!',
        'password' => 'NewPassword1234!',
        'password_confirmation' => 'NewPassword1234!',
    ])->assertTooManyRequests();

    $this->postJson('/api/user/confirm-password', [
        'password' => 'OldPassword123!',
    ])->assertTooManyRequests();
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
