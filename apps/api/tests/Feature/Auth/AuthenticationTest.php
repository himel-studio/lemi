<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('stateful login with csrf cookie authenticates user and logout invalidates session', function () {
    $user = User::factory()->create([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'Password1234!',
        'role' => UserRole::User,
    ]);

    expect($user->password)->toStartWith('$argon2id$');

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->postJson('/api/login', [
            'email' => '  JANE@EXAMPLE.COM  ',
            'password' => 'Password1234!',
        ])
        ->assertOk()
        ->assertJsonStructure([
            'id',
            'name',
            'email',
            'role',
            'is_active',
            'deactivated_at',
            'two_factor_enabled',
            'requires_two_factor_setup',
            'created_at',
            'updated_at',
        ])
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('email', 'jane@example.com')
        ->assertJsonPath('role', 'user')
        ->assertJsonPath('is_active', true)
        ->assertJsonPath('two_factor_enabled', false)
        ->assertJsonPath('requires_two_factor_setup', false);

    $this->assertAuthenticatedAs($user);

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->postJson('/api/logout')
        ->assertNoContent();

    $this->assertGuest();
});

test('public registration endpoints are disabled', function () {
    $this->postJson('/register', [
        'name' => 'Intruder',
        'email' => 'intruder@example.com',
        'password' => 'Password1234!',
        'password_confirmation' => 'Password1234!',
    ])->assertNotFound();

    $this->postJson('/api/register', [
        'name' => 'Intruder',
        'email' => 'intruder@example.com',
        'password' => 'Password1234!',
        'password_confirmation' => 'Password1234!',
    ])->assertNotFound();
});

test('invalid credentials return 422 validation error', function () {
    User::factory()->create([
        'email' => 'active@example.com',
        'password' => 'Password1234!',
    ]);

    $this->postJson('/api/login', [
        'email' => 'active@example.com',
        'password' => 'WrongPassword123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();
});

test('inactive user cannot log in', function () {
    User::factory()->inactive()->create([
        'email' => 'inactive@example.com',
        'password' => 'Password1234!',
    ]);

    $this->postJson('/api/login', [
        'email' => 'inactive@example.com',
        'password' => 'Password1234!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email'])
        ->assertJsonPath('errors.email.0', 'Your account has been deactivated.');

    $this->assertGuest();
});

test('login endpoint is rate limited', function () {
    User::factory()->create([
        'email' => 'throttle@example.com',
        'password' => 'Password1234!',
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/login', [
            'email' => 'throttle@example.com',
            'password' => 'WrongPassword123!',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/login', [
        'email' => 'throttle@example.com',
        'password' => 'WrongPassword123!',
    ])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');
});

test('atomic login rehash upgrades legacy hash and discards stale login on concurrent password change', function () {
    $legacyHash = password_hash('LegacyPassword123!', PASSWORD_ARGON2ID, [
        'memory_cost' => 2048,
        'time_cost' => 2,
        'threads' => 1,
    ]);

    expect(Hash::needsRehash($legacyHash))->toBeTrue();

    $upgradedUser = User::factory()->create([
        'email' => 'rehash-ok@example.com',
    ]);
    DB::table('users')
        ->where('id', $upgradedUser->id)
        ->update(['password' => $legacyHash]);

    $this->postJson('/api/login', [
        'email' => $upgradedUser->email,
        'password' => 'LegacyPassword123!',
    ])->assertOk();

    expect($upgradedUser->refresh()->password)->toStartWith('$argon2id$')
        ->and($upgradedUser->password)->not->toBe($legacyHash)
        ->and(Hash::needsRehash($upgradedUser->password))->toBeFalse()
        ->and(Hash::check('LegacyPassword123!', $upgradedUser->password))->toBeTrue();

    $this->postJson('/api/logout')->assertNoContent();

    $racedUser = User::factory()->create([
        'email' => 'rehash-race@example.com',
    ]);
    DB::table('users')
        ->where('id', $racedUser->id)
        ->update(['password' => $legacyHash]);

    $concurrentHash = Hash::make('ConcurrentlyUpdated123!');
    $mutated = false;

    DB::listen(function (QueryExecuted $query) use ($racedUser, $concurrentHash, &$mutated): void {
        if ($mutated) {
            return;
        }

        if (str_contains(strtolower($query->sql), 'select * from')
            && str_contains(strtolower($query->sql), 'lower(email)')
            && in_array($racedUser->email, $query->bindings, true)) {
            $mutated = true;

            DB::table('users')
                ->where('id', $racedUser->id)
                ->update(['password' => $concurrentHash]);
        }
    });

    $this->postJson('/api/login', [
        'email' => $racedUser->email,
        'password' => 'LegacyPassword123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->assertGuest();

    expect($mutated)->toBeTrue()
        ->and($racedUser->refresh()->password)->toBe($concurrentHash)
        ->and(Hash::check('ConcurrentlyUpdated123!', $racedUser->password))->toBeTrue();
});

test('login enforces independent per account ip per account and per ip rate limits', function () {
    $user = User::factory()->create([
        'email' => 'distributed@example.com',
        'password' => 'Password1234!',
    ]);

    foreach (['10.10.0.1', '10.10.0.2', '10.10.0.3'] as $ip) {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/api/login', [
                    'email' => $user->email,
                    'password' => 'WrongPassword123!',
                ])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'WrongPassword123!',
            ])
            ->assertTooManyRequests();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.4'])
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'WrongPassword123!',
        ])
        ->assertTooManyRequests();

    for ($i = 1; $i <= 20; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
            ->postJson('/api/login', [
                'email' => "spray-login-{$i}@example.com",
                'password' => 'WrongPassword123!',
            ])
            ->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
        ->postJson('/api/login', [
            'email' => 'spray-login-21@example.com',
            'password' => 'WrongPassword123!',
        ])
        ->assertTooManyRequests();
});
