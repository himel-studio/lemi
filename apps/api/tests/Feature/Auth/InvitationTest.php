<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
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
        ->and($invitation->token_hash)->not->toBe($rawToken);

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

    expect($invitation->refresh()->status())->toBe('revoked');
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

    expect(UserInvitation::query()->findOrFail($first->json('id'))->status())->toBe('revoked')
        ->and(UserInvitation::query()->findOrFail($second->json('id'))->status())->toBe('pending');
});

test('public invitation preview handles valid unknown expired revoked and accepted tokens', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $validToken = str_repeat('a', 64);
    UserInvitation::query()->create([
        'name' => 'Valid Invitee',
        'email' => 'valid@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $validToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addDay(),
    ]);

    $expiredToken = str_repeat('b', 64);
    UserInvitation::query()->create([
        'name' => 'Expired Invitee',
        'email' => 'expired@example.com',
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

    $this->getJson('/api/invitations/'.$validToken)
        ->assertOk()
        ->assertJsonPath('name', 'Valid Invitee')
        ->assertJsonPath('email', 'valid@example.com')
        ->assertJsonPath('role', 'staff')
        ->assertJsonStructure(['name', 'email', 'role', 'expires_at']);

    $this->getJson('/api/invitations/'.str_repeat('z', 64))->assertNotFound();
    $this->getJson('/api/invitations/'.$expiredToken)->assertStatus(410);
    $this->getJson('/api/invitations/'.$revokedToken)->assertStatus(410);
    $this->getJson('/api/invitations/'.$acceptedToken)->assertStatus(410);
});

test('resending rotates token and extends expiry for pending or expired invitations', function () {
    Notification::fake();

    $admin = User::factory()->admin()->withTwoFactor()->create();
    $oldToken = str_repeat('e', 64);

    $invitation = UserInvitation::query()->create([
        'name' => 'Resend User',
        'email' => 'resend@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $oldToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->subHour(),
    ]);

    $this->actingAs($admin)
        ->postJson('/api/invitations/'.$invitation->id.'/resend')
        ->assertOk()
        ->assertJsonPath('status', 'pending');

    $newToken = null;
    Notification::assertSentTo(
        new AnonymousNotifiable,
        UserInvitationNotification::class,
        function (UserInvitationNotification $notification) use (&$newToken): bool {
            $newToken = $notification->rawToken;

            return true;
        }
    );

    expect($newToken)->not->toBe($oldToken);

    $this->getJson('/api/invitations/'.$oldToken)->assertNotFound();
    $this->getJson('/api/invitations/'.$newToken)->assertOk();
});

test('accepting invitation creates active argon2id user logs them in and prevents reuse', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $rawToken = str_repeat('f', 64);

    $invitation = UserInvitation::query()->create([
        'name' => 'Invited Person',
        'email' => 'invited@example.com',
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', $rawToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->postJson('/api/invitations/'.$rawToken.'/accept', [
        'name' => 'Accepted Person',
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $response = $this->postJson('/api/invitations/'.$rawToken.'/accept', [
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
        ->and($invitation->refresh()->status())->toBe('accepted');

    $this->assertAuthenticatedAs($createdUser);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $createdUser->id);

    Auth::shouldUse('web');

    $this->postJson('/api/invitations/'.$rawToken.'/accept', [
        'name' => 'Reuse Attempt',
        'password' => 'StrongPass1234!',
        'password_confirmation' => 'StrongPass1234!',
    ])->assertStatus(410);
});

test('public invitation preview enforces rate limit', function () {
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->getJson('/api/invitations/'.str_repeat('x', 64))->assertNotFound();
    }

    $this->getJson('/api/invitations/'.str_repeat('x', 64))
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too Many Attempts.');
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
        'role' => UserRole::User,
        'token_hash' => hash('sha256', $rawToken),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->withSession([
        'auth.password_confirmed_at' => now()->unix(),
    ])
        ->postJson('/api/invitations/'.$rawToken.'/accept', [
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
        'role' => UserRole::Staff,
        'token_hash' => hash('sha256', str_repeat('i', 64)),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHour(),
    ]);

    $this->actingAs($admin)
        ->postJson('/api/invitations/'.$expired->id.'/resend')
        ->assertOk()
        ->assertJsonPath('status', 'pending');

    expect($otherPending->refresh()->status())->toBe('revoked');
});
