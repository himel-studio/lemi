<?php

use App\Models\User;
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

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->getJson('/api/sessions')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', $currentSessionId)
        ->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.0.device', 'Chrome on Windows')
        ->assertJsonPath('data.1.id', 'other-own-1')
        ->assertJsonPath('data.1.is_current', false)
        ->assertJsonPath('data.1.device', 'Safari on macOS');

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions/someone-elses-session')
        ->assertNoContent();

    expect(DB::table('sessions')->where('id', 'someone-elses-session')->exists())->toBeTrue();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions/other-own-1')
        ->assertNoContent();

    expect(DB::table('sessions')->where('id', 'other-own-1')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'other-own-2')->exists())->toBeTrue();

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $currentSessionId)
        ->deleteJson('/api/sessions')
        ->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())
        ->toBe([$currentSessionId])
        ->and($user->refresh()->remember_token)->not->toBe('initial-session-token');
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
        ->deleteJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($staff)
        ->getJson('/api/users/'.$member->id.'/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->actingAs($staff)
        ->getJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($staff)
        ->getJson('/api/users/'.$admin->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($staff)
        ->deleteJson('/api/users/'.$member->id.'/sessions/member-s1')
        ->assertForbidden();

    $this->actingAs($staff)
        ->deleteJson('/api/users/'.$member->id.'/sessions')
        ->assertForbidden();

    $this->actingAs($admin)
        ->getJson('/api/users/'.$otherStaff->id.'/sessions')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->deleteJson('/api/users/'.$member->id.'/sessions/member-s1')
        ->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $member->id)->pluck('id')->all())
        ->toBe(['member-s2']);

    $this->actingAs($admin)
        ->deleteJson('/api/users/'.$member->id.'/sessions')
        ->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0)
        ->and($member->refresh()->remember_token)->not->toBe('member-initial-token');
});

test('revoking own current session via own or admin session endpoints logs out caller', function () {
    config(['session.driver' => 'database']);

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

    $this->withCredentials()
        ->withHeaders(['Origin' => 'http://localhost:3000'])
        ->withCookie(config('session.cookie'), $sessionId)
        ->deleteJson('/api/sessions/'.$sessionId)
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
        ->deleteJson('/api/users/'.$admin->id.'/sessions/'.$adminSessionId)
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
