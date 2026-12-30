<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('user policy matrix enforces role permissions across admin staff and user', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $otherAdmin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->staff()->create();
    $otherStaff = User::factory()->staff()->create();
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    expect(Gate::forUser($admin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewAny', User::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('toggleStatus', $admin))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('toggleStatus', $otherAdmin))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('toggleStatus', $user))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('toggleStatus', $otherStaff))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('toggleStatus', $admin))->toBeFalse()
        ->and(Gate::forUser($user)->allows('toggleStatus', $otherUser))->toBeFalse();

    $this->actingAs($admin)
        ->getJson('/api/users?role=staff&status=active')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->actingAs($staff)
        ->getJson('/api/users?search='.$user->email)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $user->id);

    $this->actingAs($user)
        ->getJson('/api/users')
        ->assertForbidden();

    $this->actingAs($user)
        ->getJson('/api/users/'.$user->id)
        ->assertOk()
        ->assertJsonPath('id', $user->id);

    $this->actingAs($user)
        ->getJson('/api/users/'.$otherUser->id)
        ->assertForbidden();

    $this->actingAs($user)
        ->getJson('/api/users/999999')
        ->assertForbidden();

    $this->actingAs($user)
        ->patchJson('/api/users/'.$otherUser->id.'/status', ['is_active' => false])
        ->assertForbidden();

    $this->actingAs($user)
        ->patchJson('/api/users/999999/status', ['is_active' => false])
        ->assertForbidden();

    $this->actingAs($staff)
        ->patchJson('/api/users/'.$user->id, ['name' => 'Nope'])
        ->assertForbidden();

    $this->actingAs($staff)
        ->patchJson('/api/users/999999', ['name' => 'Nope'])
        ->assertForbidden();

    $this->actingAs($staff)
        ->patchJson('/api/users/'.$user->id.'/status', ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    $this->actingAs($staff)
        ->patchJson('/api/users/'.$otherStaff->id.'/status', ['is_active' => false])
        ->assertNotFound();

    $this->actingAs($staff)
        ->patchJson('/api/users/'.$admin->id.'/status', ['is_active' => false])
        ->assertNotFound();

    $this->actingAs($staff)
        ->patchJson('/api/users/999999/status', ['is_active' => false])
        ->assertNotFound();
});

test('blocks self demotion self deactivation and demoting or deactivating last active admin', function () {
    $onlyAdmin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($onlyAdmin)
        ->patchJson('/api/users/'.$onlyAdmin->id, [
            'role' => 'staff',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    $this->actingAs($onlyAdmin)
        ->patchJson('/api/users/'.$onlyAdmin->id.'/status', [
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', true);

    $this->actingAs($onlyAdmin)
        ->patchJson('/api/users/'.$onlyAdmin->id.'/status', [
            'is_active' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_active']);

    $inactiveAdmin = User::factory()->admin()->inactive()->create();
    $secondActiveAdmin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($onlyAdmin)
        ->patchJson('/api/users/'.$secondActiveAdmin->id.'/status', [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($onlyAdmin->refresh()->is_active)->toBeTrue()
        ->and($inactiveAdmin->refresh()->is_active)->toBeFalse();

    $this->actingAs($onlyAdmin)
        ->patchJson('/api/users/'.$onlyAdmin->id, [
            'role' => 'user',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

test('deactivating user revokes sessions and blocks active requests with account_deactivated', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $member = User::factory()->create(['password' => 'Password1234!']);

    DB::table('sessions')->insert([
        'id' => 'member-session-1',
        'user_id' => $member->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',
        'payload' => base64_encode('member'),
        'last_activity' => now()->timestamp,
    ]);

    Auth::forgetGuards();

    DB::table('password_reset_tokens')->insert([
        'email' => $member->email,
        'user_id' => $member->id,
        'token' => 'pending-reset-token',
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$member->id.'/status', [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($member->refresh()->deactivated_at)->not->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('user_id', $member->id)->exists())->toBeFalse();

    $this->actingAs($member)
        ->getJson('/api/user')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_deactivated');

    $this->actingAs($member, 'web')
        ->putJson('/api/user/password', [
            'current_password' => 'Password1234!',
            'password' => 'NewPassword1234!',
            'password_confirmation' => 'NewPassword1234!',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'account_deactivated');

    Auth::forgetGuards();

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$member->id.'/status', [
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', true)
        ->assertJsonPath('deactivated_at', null);
});

test('idempotent status toggles do not bump auth_version or repeat side effects', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $member = User::factory()->create([
        'remember_token' => 'initial-remember-token',
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$member->id.'/status', [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    $member->refresh();
    $authVersionAfterFirst = $member->auth_version;
    $rememberTokenAfterFirst = $member->remember_token;
    $deactivatedAtAfterFirst = $member->deactivated_at?->toJSON();

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$member->id.'/status', [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    $member->refresh();

    expect($member->auth_version)->toBe($authVersionAfterFirst)
        ->and($member->remember_token)->toBe($rememberTokenAfterFirst)
        ->and($member->deactivated_at?->toJSON())->toBe($deactivatedAtAfterFirst);
});

test('demoting or deactivating an admin revokes pending invitations issued by that admin', function () {
    $primaryAdmin = User::factory()->admin()->withTwoFactor()->create();
    $demotedAdmin = User::factory()->admin()->withTwoFactor()->create();
    $deactivatedAdmin = User::factory()->admin()->withTwoFactor()->create();

    $demotedInvite = UserInvitation::query()->create([
        'name' => 'Demoted Admin Invite',
        'email' => 'demoted-invite@example.com',
        'pending_email' => 'demoted-invite@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', str_repeat('p', 64)),
        'invited_by' => $demotedAdmin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $deactivatedInvite = UserInvitation::query()->create([
        'name' => 'Deactivated Admin Invite',
        'email' => 'deactivated-invite@example.com',
        'pending_email' => 'deactivated-invite@example.com',
        'role' => UserRole::User,
        'token_hash' => hash('sha256', str_repeat('q', 64)),
        'invited_by' => $deactivatedAdmin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->actingAs($primaryAdmin)
        ->patchJson('/api/users/'.$demotedAdmin->id, [
            'role' => 'staff',
        ])
        ->assertOk()
        ->assertJsonPath('role', 'staff');

    $this->actingAs($primaryAdmin)
        ->patchJson('/api/users/'.$deactivatedAdmin->id.'/status', [
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('is_active', false);

    $demotedInvite->refresh();
    $deactivatedInvite->refresh();

    expect($demotedInvite->status())->toBe('revoked')
        ->and($demotedInvite->pending_email)->toBeNull()
        ->and($deactivatedInvite->status())->toBe('revoked')
        ->and($deactivatedInvite->pending_email)->toBeNull();
});

test('directory search enforces search length and pagination bounds', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->getJson('/api/users?search='.str_repeat('a', 101))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['search']);

    $this->actingAs($admin)
        ->getJson('/api/users?per_page=100&page=500')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('meta.current_page', 100);
});

test('changing a user role revokes all of that users sessions and rotates remember token', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $member = User::factory()->create([
        'role' => UserRole::User,
        'remember_token' => 'before-role-change',
    ]);

    DB::table('sessions')->insert([
        'id' => 'role-change-session',
        'user_id' => $member->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Firefox',
        'payload' => base64_encode('role'),
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$member->id, [
            'role' => 'staff',
        ])
        ->assertOk()
        ->assertJsonPath('role', 'staff');

    expect(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0)
        ->and($member->refresh()->remember_token)->not->toBe('before-role-change');
});

test('unauthorized user submitting existing email to update user receives 403 not 422', function () {
    $existing = User::factory()->create(['email' => 'taken-email@example.com']);
    $target = User::factory()->create();
    $caller = User::factory()->create();

    $this->actingAs($caller)
        ->patchJson('/api/users/'.$target->id, [
            'email' => $existing->email,
        ])
        ->assertForbidden();
});

test('user search escapes like wildcards literally', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $literal = User::factory()->create([
        'name' => 'Promo 100%_Match',
        'email' => 'literal@example.com',
    ]);
    User::factory()->create([
        'name' => 'Promo 1000XMatch',
        'email' => 'other@example.com',
    ]);

    $this->actingAs($admin)
        ->getJson('/api/users?search='.urlencode('100%_'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $literal->id);
});

test('promoting staff without two factor to admin revokes sessions and enforces two factor setup', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->staff()->create();

    DB::table('sessions')->insert([
        'id' => 'staff-pre-promo-session',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome',
        'payload' => base64_encode('promo'),
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$staff->id, [
            'role' => 'admin',
        ])
        ->assertOk()
        ->assertJsonPath('role', 'admin')
        ->assertJsonPath('requires_two_factor_setup', true);

    expect(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(0);

    Auth::forgetGuards();

    $this->actingAs($staff->refresh())
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('role', 'admin')
        ->assertJsonPath('requires_two_factor_setup', true);

    $this->actingAs($staff)
        ->getJson('/api/users')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');
});

test('updating a user email deletes pending password reset tokens by user_id and previous email', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $user = User::factory()->create([
        'email' => 'old-address@example.com',
    ]);

    DB::table('password_reset_tokens')->insert([
        [
            'email' => $user->email,
            'user_id' => null,
            'token' => Hash::make('pending-token-by-email'),
            'created_at' => now(),
        ],
        [
            'email' => 'alias-address@example.com',
            'user_id' => $user->id,
            'token' => Hash::make('pending-token-by-user-id'),
            'created_at' => now(),
        ],
    ]);

    $this->actingAs($admin)
        ->patchJson('/api/users/'.$user->id, [
            'email' => 'new-address@example.com',
        ])
        ->assertOk()
        ->assertJsonPath('email', 'new-address@example.com');

    expect(DB::table('password_reset_tokens')->where('email', 'old-address@example.com')->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('user_id', $user->id)->exists())->toBeFalse();
});
