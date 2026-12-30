<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('only admin can create resend and revoke invitations while staff can list', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->staff()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/invitations')
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson('/api/invitations', [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'role' => 'user',
        ])
        ->assertForbidden();

    $this->actingAs($staff)
        ->postJson('/api/invitations', [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'role' => 'user',
        ])
        ->assertForbidden();

    $this->actingAs($staff)
        ->postJson('/api/invitations/999999/resend')
        ->assertForbidden();

    $this->actingAs($staff)
        ->deleteJson('/api/invitations/999999')
        ->assertForbidden();

    $created = $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Jane Doe',
            'email' => 'JANE@example.com',
            'role' => 'staff',
        ])
        ->assertCreated()
        ->assertJsonPath('name', 'Jane Doe')
        ->assertJsonPath('email', 'jane@example.com')
        ->assertJsonPath('role', 'staff')
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('invited_by.id', $admin->id);

    $invitation = UserInvitation::query()->findOrFail($created->json('id'));

    $rawToken = null;
    Notification::assertSentTo(
        new AnonymousNotifiable,
        UserInvitationNotification::class,
        function (UserInvitationNotification $notification, array $channels, object $notifiable) use (&$rawToken, $invitation): bool {
            $rawToken = $notification->rawToken;
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'jane@example.com'
                && str_contains($mail->actionUrl, config('app.frontend_url').'/accept-invitation?token='.$rawToken)
                && $notification->invitation->is($invitation);
        }
    );

    expect($rawToken)->toBeString()->toHaveLength(64)
        ->and($invitation->token_hash)->toBe(hash('sha256', $rawToken))
        ->and($invitation->token_hash)->not->toBe($rawToken)
        ->and($invitation->pending_email)->toBe('jane@example.com');

    $this->actingAs($staff)
        ->getJson('/api/invitations?status=pending')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $invitation->id);

    $this->actingAs($staff)
        ->postJson('/api/invitations/'.$invitation->id.'/resend')
        ->assertForbidden();

    $this->actingAs($staff)
        ->deleteJson('/api/invitations/'.$invitation->id)
        ->assertForbidden();

    $this->actingAs($admin)
        ->deleteJson('/api/invitations/'.$invitation->id)
        ->assertNoContent();

    $invitation->refresh();

    expect($invitation->status())->toBe('revoked')
        ->and($invitation->pending_email)->toBeNull();
});

test('creating invitation rejects existing user email and revokes prior pending invite', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();
    $existing = User::factory()->create(['email' => 'existing@example.com']);

    $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'email' => $existing->email,
            'role' => 'user',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $first = $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'email' => 'repeat@example.com',
            'role' => 'user',
        ])
        ->assertCreated();

    $second = $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'email' => 'repeat@example.com',
            'role' => 'staff',
        ])
        ->assertCreated();

    $firstModel = UserInvitation::query()->findOrFail($first->json('id'));
    $secondModel = UserInvitation::query()->findOrFail($second->json('id'));

    expect($firstModel->status())->toBe('revoked')
        ->and($firstModel->pending_email)->toBeNull()
        ->and($secondModel->status())->toBe('pending')
        ->and($secondModel->pending_email)->toBe('repeat@example.com');
});

test('pending_email uniqueness prevents conflicting pending grants and retiring expired invites succeeds', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();

    $expired = UserInvitation::query()->create([
        'name' => 'Unique Pending',
        'email' => 'unique-pending@example.com',
        'pending_email' => 'unique-pending@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', str_repeat('u', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->subMinute(),
    ]);

    expect(fn () => DB::transaction(fn () => UserInvitation::query()->create([
        'name' => 'Duplicate Pending',
        'email' => 'unique-pending@example.com',
        'pending_email' => 'unique-pending@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', str_repeat('v', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHour(),
    ])))->toThrow(UniqueConstraintViolationException::class);

    $created = $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Replacement',
            'email' => 'unique-pending@example.com',
            'role' => 'staff',
        ])
        ->assertCreated();

    expect($expired->refresh()->pending_email)->toBeNull()
        ->and($expired->status())->toBe('expired')
        ->and(UserInvitation::query()->findOrFail($created->json('id'))->pending_email)->toBe('unique-pending@example.com');
});

test('public invitation preview handles valid unknown expired revoked accepted tokens and legacy url routes are removed', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $validToken = str_repeat('a', 64);
    UserInvitation::query()->create([
        'name' => 'Valid Invitee',
        'email' => 'valid@example.com',
        'pending_email' => 'valid@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $validToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addDay(),
    ]);

    $expiredToken = str_repeat('b', 64);
    UserInvitation::query()->create([
        'name' => 'Expired Invitee',
        'email' => 'expired@example.com',
        'pending_email' => 'expired@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $expiredToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->subMinute(),
    ]);

    $revokedToken = str_repeat('c', 64);
    UserInvitation::query()->create([
        'name' => 'Revoked Invitee',
        'email' => 'revoked@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $revokedToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addDay(),
        'revoked_at' => now(),
    ]);

    $acceptedToken = str_repeat('d', 64);
    UserInvitation::query()->create([
        'name' => 'Accepted Invitee',
        'email' => 'accepted@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $acceptedToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addDay(),
        'accepted_at' => now(),
    ]);

    $legacyPreview = $this->getJson('/api/invitations/'.$validToken);
    expect($legacyPreview->status())->toBeIn([404, 405]);

    $legacyAccept = $this->postJson('/api/invitations/'.$validToken.'/accept', [
        'name' => 'Legacy Attempt',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ]);
    expect($legacyAccept->status())->toBeIn([404, 405]);

    $this->postJson('/api/invitations/preview', ['token' => $validToken])
        ->assertOk()
        ->assertJsonPath('name', 'Valid Invitee')
        ->assertJsonPath('email', 'valid@example.com')
        ->assertJsonPath('role', 'staff')
        ->assertJsonStructure(['name', 'email', 'role', 'expires_at']);

    $this->postJson('/api/invitations/preview', ['token' => str_repeat('z', 64)])->assertNotFound();
    $this->postJson('/api/invitations/preview', ['token' => $expiredToken])->assertStatus(410);
    $this->postJson('/api/invitations/preview', ['token' => $revokedToken])->assertStatus(410);
    $this->postJson('/api/invitations/preview', ['token' => $acceptedToken])->assertStatus(410);
    $this->postJson('/api/invitations/preview', ['token' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);
});

test('resending rotates token transfers grantor ownership and invalidates superseded token', function () {
    Notification::fake();

    $originalAdmin = User::factory()->admin()->withTwoFactor()->create();
    $resendingAdmin = User::factory()->admin()->withTwoFactor()->create();
    $oldToken = str_repeat('e', 64);

    $invitation = UserInvitation::query()->create([
        'name' => 'Resend User',
        'email' => 'resend@example.com',
        'pending_email' => 'resend@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $oldToken),
        'invited_by' => $originalAdmin->id,
        'expires_at' => now()->subHour(),
    ]);

    $this->actingAs($resendingAdmin)
        ->postJson('/api/invitations/'.$invitation->id.'/resend')
        ->assertOk()
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('invited_by.id', $resendingAdmin->id);

    $newToken = null;
    Notification::assertSentTo(
        new AnonymousNotifiable,
        UserInvitationNotification::class,
        function (UserInvitationNotification $notification) use (&$newToken): bool {
            $newToken = $notification->rawToken;

            return true;
        }
    );

    expect($newToken)->not->toBe($oldToken)
        ->and($invitation->refresh()->invited_by)->toBe($resendingAdmin->id)
        ->and($invitation->pending_email)->toBe('resend@example.com');

    Auth::forgetGuards();
    Auth::shouldUse('web');

    $this->postJson('/api/invitations/preview', ['token' => $oldToken])->assertNotFound();
    $this->postJson('/api/invitations/accept', [
        'token' => $oldToken,
        'name' => 'Superseded',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ])->assertNotFound();

    $this->postJson('/api/invitations/preview', ['token' => $newToken])->assertOk();
});

test('accepting invitation creates active argon2id user logs them in rejects oversized password and prevents reuse', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $rawToken = str_repeat('f', 64);

    $invitation = UserInvitation::query()->create([
        'name' => 'Invited Person',
        'email' => 'invited@example.com',
        'pending_email' => 'invited@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $rawToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->postJson('/api/invitations/accept', [
        'token' => $rawToken,
        'name' => 'Accepted Person',
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $oversizedPassword = 'Aa1'.str_repeat('x', 126);

    $this->postJson('/api/invitations/accept', [
        'token' => $rawToken,
        'name' => 'Accepted Person',
        'password' => $oversizedPassword,
        'password_confirmation' => $oversizedPassword,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $response = $this->postJson('/api/invitations/accept', [
        'token' => $rawToken,
        'name' => 'Accepted Person',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ])
        ->assertCreated()
        ->assertJsonPath('name', 'Accepted Person')
        ->assertJsonPath('email', 'invited@example.com')
        ->assertJsonPath('role', 'staff')
        ->assertJsonPath('is_active', true);

    $createdUser = User::query()->findOrFail($response->json('id'));

    expect($createdUser->password)->toStartWith('$argon2id$')
        ->and(Hash::check('StrongPass1234!', $createdUser->password))->toBeTrue()
        ->and($invitation->refresh()->status())->toBe('accepted')
        ->and($invitation->pending_email)->toBeNull();

    $this->assertAuthenticatedAs($createdUser);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $createdUser->id);

    Auth::shouldUse('web');

    $this->postJson('/api/invitations/accept', [
        'token' => $rawToken,
        'name' => 'Reuse Attempt',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ])->assertStatus(410);
});

test('accepting invitation fails with 410 and revokes invite when issuer loses admin authority', function () {
    $issuer = User::factory()->admin()->withTwoFactor()->create();
    $rawToken = str_repeat('m', 64);

    $invitation = UserInvitation::query()->create([
        'name' => 'Blocked Invitee',
        'email' => 'revoked-issuer@example.com',
        'pending_email' => 'revoked-issuer@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $rawToken),
        'invited_by' => $issuer->id,
        'expires_at' => now()->addHours(24),
    ]);

    $issuer->forceFill([
        'role' => UserRole::Staff,
    ])->save();

    $this->postJson('/api/invitations/accept', [
        'token' => $rawToken,
        'name' => 'Blocked Invitee',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ])
        ->assertStatus(410)
        ->assertJsonPath('message', 'This invitation is no longer valid.');

    $invitation->refresh();

    expect($invitation->status())->toBe('revoked')
        ->and($invitation->pending_email)->toBeNull()
        ->and(User::query()->where('email', 'revoked-issuer@example.com')->exists())->toBeFalse();
});

test('invitation notification escapes markdown syntax and strips newlines in greeting name', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $invitation = UserInvitation::query()->create([
        'name' => "[Click](https://evil.example)\r\n**Bold** _italic_ `code`",
        'email' => 'markdown@example.com',
        'pending_email' => 'markdown@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', str_repeat('n', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $mail = (new UserInvitationNotification($invitation, str_repeat('n', 64)))
        ->toMail(new AnonymousNotifiable);

    expect($mail->greeting)->not->toContain("\n")
        ->and($mail->greeting)->not->toContain("\r")
        ->and($mail->greeting)->not->toContain('[Click](https://evil.example)')
        ->and($mail->greeting)->toContain('\[Click\]\(https://evil\.example\)')
        ->and($mail->greeting)->toContain('\*\*Bold\*\*')
        ->and($mail->greeting)->toContain('\_italic\_')
        ->and($mail->greeting)->toContain('\`code\`');
});

test('public invitation preview rate limit does not exhaust invitations-admin rate limit', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();
    $throttled = false;

    for ($attempt = 0; $attempt < 30; $attempt++) {
        $response = $this->postJson('/api/invitations/preview', [
            'token' => str_repeat('x', 64),
        ]);

        if ($response->status() === 429) {
            $response->assertJsonPath('message', 'Too Many Attempts.');
            $throttled = true;
            break;
        }

        $response->assertNotFound();
    }

    expect($throttled)->toBeTrue();

    $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Still Allowed',
            'email' => 'still-allowed@example.com',
            'role' => 'user',
        ])
        ->assertCreated();
});

test('delivery budget limits repeated invitation sends to the same recipient across store and resend', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Budget Target',
            'email' => 'budget@example.com',
            'role' => 'user',
        ])
        ->assertCreated();

    $invitationId = $created->json('id');

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->actingAs($admin)
            ->postJson('/api/invitations/'.$invitationId.'/resend')
            ->assertOk();
    }

    $this->actingAs($admin)
        ->postJson('/api/invitations/'.$invitationId.'/resend')
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');

    $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Budget Target Again',
            'email' => 'budget@example.com',
            'role' => 'user',
        ])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');

    $this->actingAs($admin)
        ->postJson('/api/invitations', [
            'name' => 'Different Recipient',
            'email' => 'different-recipient@example.com',
            'role' => 'user',
        ])
        ->assertCreated();

    Notification::assertSentTimes(UserInvitationNotification::class, 6);
});

test('unauthorized user submitting existing email to store invitation receives 403 not 422', function () {
    $existing = User::factory()->create(['email' => 'secret-user@example.com']);
    $caller = User::factory()->create();

    $this->actingAs($caller)
        ->postJson('/api/invitations', [
            'name' => 'Probe',
            'email' => $existing->email,
            'role' => 'user',
        ])
        ->assertForbidden();
});

test('accepting an invitation clears prior session attributes such as password confirmation', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $rawToken = str_repeat('g', 64);

    UserInvitation::query()->create([
        'name' => 'Fresh Session User',
        'email' => 'fresh-session@example.com',
        'pending_email' => 'fresh-session@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $rawToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->withSession([
        'auth.password_confirmed_at' => now()->unix(),
    ])
        ->postJson('/api/invitations/accept', [
            'token' => $rawToken,
            'name' => 'Fresh Session User',
            'password' => 'StrongPass1234!',
            'password_confirmation' => 'StrongPass1234!',
        ])
        ->assertCreated();

    $this->getJson('/api/user/confirmed-password-status')
        ->assertOk()
        ->assertExactJson(['confirmed' => false]);
});

test('resending an invitation revokes other pending invitations for the same email', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();

    $expired = UserInvitation::query()->create([
        'name' => 'Same Email',
        'email' => 'dual@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', str_repeat('h', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->subHour(),
    ]);

    $otherPending = UserInvitation::query()->create([
        'name' => 'Same Email',
        'email' => 'dual@example.com',
        'pending_email' => 'dual@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', str_repeat('i', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHour(),
    ]);

    $this->actingAs($admin)
        ->postJson('/api/invitations/'.$expired->id.'/resend')
        ->assertOk()
        ->assertJsonPath('status', 'pending');

    expect($otherPending->refresh()->status())->toBe('revoked')
        ->and($otherPending->pending_email)->toBeNull()
        ->and($expired->refresh()->pending_email)->toBe('dual@example.com');
});
