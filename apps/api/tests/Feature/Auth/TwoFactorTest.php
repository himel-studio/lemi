<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

test('user can confirm password enable confirm and authenticate with totp and recovery code', function () {
    $user = User::factory()->create([
        'email' => 'totp@example.com',
        'password' => 'Password1234!',
    ]);

    $this->actingAs($user);

    $this->postJson('/api/user/two-factor-authentication')
        ->assertStatus(423);

    $this->getJson('/api/user/confirmed-password-status')
        ->assertOk()
        ->assertExactJson(['confirmed' => false]);

    $this->postJson('/api/user/confirm-password', [
        'password' => 'Password1234!',
    ])->assertCreated();

    $this->getJson('/api/user/confirmed-password-status')
        ->assertOk()
        ->assertExactJson(['confirmed' => true]);

    $this->postJson('/api/user/two-factor-authentication')
        ->assertOk();

    $qrResponse = $this->getJson('/api/user/two-factor-qr-code')
        ->assertOk()
        ->assertJsonStructure(['svg', 'url']);

    expect($qrResponse->json('svg'))->toContain('<svg');

    $secret = $this->getJson('/api/user/two-factor-secret-key')
        ->assertOk()
        ->json('secretKey');

    expect($secret)->toBeString()->not->toBeEmpty();

    $validCode = app(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson('/api/user/confirmed-two-factor-authentication', [
        'code' => $validCode,
    ])->assertOk();

    $recoveryCodes = $this->getJson('/api/user/two-factor-recovery-codes')
        ->assertOk()
        ->json();

    expect($recoveryCodes)->toBeArray()->toHaveCount(8);

    $this->postJson('/api/user/two-factor-recovery-codes')
        ->assertOk();

    $regeneratedCodes = $this->getJson('/api/user/two-factor-recovery-codes')
        ->assertOk()
        ->json();

    expect($regeneratedCodes)->toBeArray()->toHaveCount(8)
        ->and($regeneratedCodes)->not->toBe($recoveryCodes);

    $this->postJson('/api/logout')->assertNoContent();

    $this->postJson('/api/login', [
        'email' => 'totp@example.com',
        'password' => 'Password1234!',
    ])
        ->assertOk()
        ->assertExactJson(['two_factor' => true]);

    $this->assertGuest();

    Cache::flush();

    $this->postJson('/api/two-factor-challenge', [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])
        ->assertOk()
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('two_factor_enabled', true);

    $this->assertAuthenticatedAs($user);

    $this->postJson('/api/logout')->assertNoContent();

    $this->postJson('/api/login', [
        'email' => 'totp@example.com',
        'password' => 'Password1234!',
    ])
        ->assertOk()
        ->assertExactJson(['two_factor' => true]);

    $usedRecoveryCode = $regeneratedCodes[0];

    $this->postJson('/api/two-factor-challenge', [
        'recovery_code' => $usedRecoveryCode,
    ])
        ->assertOk()
        ->assertJsonPath('id', $user->id);

    $this->assertAuthenticatedAs($user);

    expect($user->refresh()->recoveryCodes())->not->toContain($usedRecoveryCode);
});

test('two factor challenge rejects invalid codes and enforces rate limit', function () {
    $user = User::factory()->withTwoFactor()->create([
        'email' => 'challenged@example.com',
        'password' => 'Password1234!',
    ]);

    $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'Password1234!',
    ])
        ->assertOk()
        ->assertExactJson(['two_factor' => true]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/two-factor-challenge', [
            'code' => '000000',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/two-factor-challenge', [
        'code' => '000000',
    ])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');
});

test('admin without two factor is blocked on protected routes but can complete setup', function () {
    $admin = User::factory()->admin()->create([
        'password' => 'Password1234!',
    ]);

    $this->actingAs($admin);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('role', 'admin')
        ->assertJsonPath('two_factor_enabled', false)
        ->assertJsonPath('requires_two_factor_setup', true);

    $this->getJson('/api/users')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');

    $this->getJson('/api/sessions')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');

    $this->getJson('/api/invitations')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');

    $this->postJson('/api/user/confirm-password', [
        'password' => 'Password1234!',
    ])->assertCreated();

    $this->postJson('/api/user/two-factor-authentication')
        ->assertOk();

    $secret = $this->getJson('/api/user/two-factor-secret-key')
        ->assertOk()
        ->json('secretKey');

    $this->postJson('/api/user/confirmed-two-factor-authentication', [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertOk();

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('two_factor_enabled', true)
        ->assertJsonPath('requires_two_factor_setup', false);

    $this->getJson('/api/users')->assertOk();
});

test('admin cannot disable two factor while staff and user can', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create([
        'password' => 'Password1234!',
    ]);

    $this->actingAs($admin);

    $this->postJson('/api/user/confirm-password', [
        'password' => 'Password1234!',
    ])->assertCreated();

    $this->deleteJson('/api/user/two-factor-authentication')
        ->assertForbidden();

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeTrue();

    foreach ([User::factory()->staff()->withTwoFactor()->create(['password' => 'Password1234!']), User::factory()->withTwoFactor()->create(['password' => 'Password1234!'])] as $nonAdmin) {
        session()->flush();
        $this->actingAs($nonAdmin, 'web');

        $this->postJson('/api/user/confirm-password', [
            'password' => 'Password1234!',
        ])->assertCreated();

        $this->deleteJson('/api/user/two-factor-authentication')
            ->assertOk();

        expect($nonAdmin->refresh()->hasTwoFactorEnabled())->toBeFalse();
    }
});

test('deactivating a user between login and two factor challenge blocks authentication', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->withTwoFactor($secret)->create([
        'email' => 'mid-challenge@example.com',
        'password' => 'Password1234!',
    ]);

    $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'Password1234!',
    ])
        ->assertOk()
        ->assertExactJson(['two_factor' => true]);

    $user->forceFill([
        'is_active' => false,
        'deactivated_at' => now(),
    ])->save();

    $this->postJson('/api/two-factor-challenge', [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code'])
        ->assertJsonPath('errors.code.0', 'Your account has been deactivated.');

    $this->assertGuest();
});

test('confirmed two factor users including admins cannot force rotate secret', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create([
        'password' => 'Password1234!',
    ]);
    $user = User::factory()->withTwoFactor()->create([
        'password' => 'Password1234!',
    ]);

    foreach ([$admin, $user] as $account) {
        $originalSecret = $account->two_factor_secret;
        $originalRecoveryCodes = $account->two_factor_recovery_codes;

        session()->flush();
        $this->actingAs($account, 'web');

        $this->postJson('/api/user/confirm-password', [
            'password' => 'Password1234!',
        ])->assertCreated();

        $this->postJson('/api/user/two-factor-authentication', [
            'force' => true,
        ])->assertForbidden();

        $account->refresh();

        expect($account->two_factor_secret)->toBe($originalSecret)
            ->and($account->two_factor_recovery_codes)->toBe($originalRecoveryCodes);
    }
});
