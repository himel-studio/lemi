<?php

use App\Models\User;
use App\Services\SessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('user can list own sessions revoke one and revoke all others', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create([
        'email' => 'sessions-owner@example.com',
        'password' => 'Password1234!',
        'remember_token' => 'initial-session-token',
    ]);
    $otherUser = User::factory()->create();

    $this->withHeaders([
        'Origin' => 'http://localhost:3000',
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0.0.0 Safari/537.36',
    ])
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Password1234!',
        ])
        ->assertOk();

    $currentSessionId = DB::table('sessions')
        ->where('user_id', $user->id)
        ->value('id');

    expect($currentSessionId)->toBeString()->not->toBeEmpty();

    DB::table('sessions')->insert([
        [
            'id' => 'other-own-1',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Safari/605.1.15',
            'payload' => base64_encode('other1'),
            'last_activity' => now()->subMinutes(5)->timestamp,
        ],
        [
            'id' => 'other-own-2',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.6',
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/131.0',
            'payload' => base64_encode('other2'),
            'last_activity' => now()->subMinutes(10)->timestamp,
        ],
        [
            'id' => 'someone-elses-session',
            'user_id' => $otherUser->id,
            'ip_address' => '192.168.1.9',
            'user_agent' => 'Chrome/130.0',
            'payload' => base64_encode('foreign'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $sessionManager = app(SessionManager::class);
    $expectedCurrentRef = $sessionManager->opaqueReference($user, $currentSessionId);
    $expectedOther1Ref = $sessionManager->opaqueReference($user, 'other-own-1');
    $foreignRef = $sessionManager->opaqueReference($otherUser, 'someone-elses-session');

    $listResponse = $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->getJson('/api/sessions')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', $expectedCurrentRef)
        ->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.0.device', 'Chrome on Windows')
        ->assertJsonPath('data.1.id', $expectedOther1Ref)
        ->assertJsonPath('data.1.is_current', false)
        ->assertJsonPath('data.1.device', 'Safari on macOS');

    expect($listResponse->json('data.0.id'))->not->toBe($currentSessionId)
        ->and($listResponse->json('data.1.id'))->not->toBe('other-own-1');

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions/other-own-1')
        ->assertNoContent();

    expect(DB::table('sessions')->where('id', 'other-own-1')->exists())->toBeTrue();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions/'.$foreignRef)
        ->assertNoContent();

    expect(DB::table('sessions')->where('id', 'someone-elses-session')->exists())->toBeTrue();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions/'.$expectedOther1Ref)
        ->assertNoContent();

    $tokenAfterRevokeOne = $user->refresh()->remember_token;

    expect(DB::table('sessions')->where('id', 'other-own-1')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'other-own-2')->exists())->toBeTrue()
        ->and($tokenAfterRevokeOne)->not->toBe('initial-session-token');

    $versionBeforeRevokeOthers = (int) $user->auth_version;

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions')
        ->assertNoContent();

    $user->refresh();

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())
        ->toBe([$currentSessionId])
        ->and($user->remember_token)->not->toBe($tokenAfterRevokeOne)
        ->and($user->auth_version)->toBe($versionBeforeRevokeOthers + 1);
});

test('admin can view and revoke another users sessions while staff can only view user role sessions', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->staff()->create();
    $otherStaff = User::factory()->staff()->create();
    $member = User::factory()->create([
        'remember_token' => 'member-initial-token',
    ]);

    DB::table('sessions')->insert([
        [
            'id' => 'member-s1',
            'user_id' => $member->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',
            'payload' => base64_encode('m1'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'member-s2',
            'user_id' => $member->id,
            'ip_address' => '127.0.0.2',
            'user_agent' => 'Mozilla/5.0 (Linux) Firefox/130.0',
            'payload' => base64_encode('m2'),
            'last_activity' => now()->subMinute()->timestamp,
        ],
        [
            'id' => 'staff-s1',
            'user_id' => $otherStaff->id,
            'ip_address' => '127.0.0.3',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1',
            'payload' => base64_encode('s1'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $this->actingAs($member)
        ->getJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($member)
        ->getJson('/api/users/999999/sessions')
        ->assertForbidden();

    $this->actingAs($member)
        ->deleteJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertForbidden();

    $staffListResponse = $this->actingAs($staff)
        ->getJson('/api/users/'.$member->id.'/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $memberSession1Ref = $staffListResponse->json('data.0.id');

    expect($memberSession1Ref)->toBeString()->not->toBe('member-s1');

    $this->actingAs($staff)
        ->getJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertNotFound();

    $this->actingAs($staff)
        ->getJson('/api/users/'.$admin->id.'/sessions')
        ->assertNotFound();

    $this->actingAs($staff)
        ->getJson('/api/users/999999/sessions')
        ->assertNotFound();

    $this->actingAs($staff)
        ->deleteJson('/api/users/'.$member->id.'/sessions/'.$memberSession1Ref)
        ->assertForbidden();

    $this->actingAs($staff)
        ->deleteJson('/api/users/'.$member->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($admin)
        ->getJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->deleteJson('/api/users/'.$member->id.'/sessions/'.$memberSession1Ref)
        ->assertNoContent();

    $tokenAfterSingleRevoke = $member->refresh()->remember_token;

    expect(DB::table('sessions')->where('user_id', $member->id)->pluck('id')->all())
        ->toBe(['member-s2'])
        ->and($tokenAfterSingleRevoke)->not->toBe('member-initial-token');

    $versionBeforeRevokeAll = (int) $member->auth_version;

    $this->actingAs($admin)
        ->deleteJson('/api/users/'.$member->id.'/sessions')
        ->assertNoContent();

    $member->refresh();

    expect(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0)
        ->and($member->remember_token)->not->toBe($tokenAfterSingleRevoke)
        ->and($member->auth_version)->toBe($versionBeforeRevokeAll + 1);
});

test('revoking own current session via own or admin session endpoints logs out caller', function () {
    config(['session.driver' => 'database']);

    $sessionManager = app(SessionManager::class);

    $user = User::factory()->create([
        'email' => 'self-revoke@example.com',
        'password' => 'Password1234!',
    ]);

    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Password1234!',
        ])
        ->assertOk();

    $sessionId = DB::table('sessions')->where('user_id', $user->id)->value('id');
    $sessionRef = $sessionManager->opaqueReference($user, $sessionId);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $sessionId)
        ->deleteJson('/api/sessions/'.$sessionRef)
        ->assertNoContent();

    $this->assertGuest('web');
    Auth::forgetGuards();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $sessionId)
        ->getJson('/api/user')
        ->assertUnauthorized();

    $admin = User::factory()->admin()->withTwoFactor()->create([
        'email' => 'admin-self-revoke@example.com',
        'password' => 'Password1234!',
    ]);

    Auth::shouldUse('web');
    session()->flush();
    $this->actingAs($admin, 'web');
    $adminSessionId = Str::random(40);
    $adminSessionRef = $sessionManager->opaqueReference($admin, $adminSessionId);
    DB::table('sessions')->insert([
        'id' => $adminSessionId,
        'user_id' => $admin->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome',
        'payload' => base64_encode('admin'),
        'last_activity' => now()->timestamp,
    ]);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $adminSessionId)
        ->deleteJson('/api/users/'.$admin->id.'/sessions/'.$adminSessionRef)
        ->assertNoContent();

    $this->assertGuest('web');
    Auth::forgetGuards();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $adminSessionId)
        ->getJson('/api/user')
        ->assertUnauthorized();

    Auth::shouldUse('web');
    session()->flush();
    $this->actingAs($admin, 'web');
    $adminSessionId2 = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $adminSessionId2,
        'user_id' => $admin->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome',
        'payload' => base64_encode('admin2'),
        'last_activity' => now()->timestamp,
    ]);

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $adminSessionId2)
        ->deleteJson('/api/users/'.$admin->id.'/sessions')
        ->assertNoContent();

    $this->assertGuest('web');
    Auth::forgetGuards();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $adminSessionId2)
        ->getJson('/api/user')
        ->assertUnauthorized();
});

test('session manager rejects unsupported session drivers', function (string $driver) {
    config(['session.driver' => $driver]);

    expect(fn () => app(SessionManager::class)->assertSupportedDriver())
        ->toThrow(RuntimeException::class);
})->with(['file', 'redis', 'cookie']);

test('session manager rotates remember token when revoking a single session', function () {
    $user = User::factory()->create([
        'remember_token' => 'before-single-revoke-token',
    ]);

    DB::table('sessions')->insert([
        'id' => 'single-revoke-session',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome',
        'payload' => base64_encode('payload'),
        'last_activity' => now()->timestamp,
    ]);

    $sessionManager = app(SessionManager::class);
    $ref = $sessionManager->opaqueReference($user, 'single-revoke-session');

    expect($sessionManager->revokeOne($user, 'single-revoke-session'))->toBeNull()
        ->and($user->refresh()->remember_token)->toBe('before-single-revoke-token');

    expect($sessionManager->revokeOne($user, $ref))->toBe('single-revoke-session')
        ->and($user->refresh()->remember_token)->not->toBe('before-single-revoke-token');
});

test('admin middleware rejects password-only session once two factor is enabled', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create([
        'two_factor_version' => 2,
    ]);

    $this->actingAs($admin)
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withSession([
            'auth.session_version' => (int) $admin->auth_version,
            'auth.two_factor_verified' => false,
        ])
        ->getJson('/api/sessions')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'two_factor_verification_required');

    $this->assertGuest('web');

    $this->actingAs($admin)
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withSession([
            'auth.session_version' => (int) $admin->auth_version,
            'auth.two_factor_verified' => [
                'user_id' => $admin->id,
                'version' => 1,
            ],
        ])
        ->getJson('/api/sessions')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'two_factor_verification_required');

    $this->assertGuest('web');

    $this->actingAs($admin)
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withSession([
            'auth.session_version' => (int) $admin->auth_version,
            'auth.two_factor_verified' => [
                'user_id' => $admin->id,
                'version' => 2,
            ],
        ])
        ->getJson('/api/sessions')
        ->assertOk();
});

test('active middleware invalidates sessions with stale auth version', function () {
    $user = User::factory()->create([
        'auth_version' => 3,
    ]);

    $this->actingAs($user)
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withSession([
            'auth.session_version' => 2,
        ])
        ->getJson('/api/user')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'session_invalidated');

    $this->assertGuest('web');

    $this->actingAs($user)
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withSession([
            'auth.session_version' => 3,
        ])
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});
