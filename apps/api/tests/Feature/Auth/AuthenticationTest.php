<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
