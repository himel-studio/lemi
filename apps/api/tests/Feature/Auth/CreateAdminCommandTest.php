<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('create admin command creates an active admin with argon2id password', function () {
    $this->artisan('app:create-admin')
        ->expectsQuestion('Admin full name', 'System Admin')
        ->expectsQuestion('Admin email address', 'Root@Lemi.Local')
        ->expectsQuestion('Admin password', 'SuperSecret123!')
        ->expectsQuestion('Confirm admin password', 'SuperSecret123!')
        ->expectsOutput('Admin account created for root@lemi.local.')
        ->assertExitCode(0);

    $admin = User::query()->where('email', 'root@lemi.local')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->name)->toBe('System Admin')
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->password)->toStartWith('$argon2id$')
        ->and(Hash::check('SuperSecret123!', $admin->password))->toBeTrue();
});

test('create admin command rejects duplicate emails and weak passwords', function () {
    User::factory()->admin()->create([
        'email' => 'taken@lemi.local',
    ]);

    $this->artisan('app:create-admin')
        ->expectsQuestion('Admin full name', 'Duplicate Admin')
        ->expectsQuestion('Admin email address', 'taken@lemi.local')
        ->expectsQuestion('Admin password', 'SuperSecret123!')
        ->expectsQuestion('Confirm admin password', 'SuperSecret123!')
        ->expectsOutput('A user with this email address already exists.')
        ->assertExitCode(1);

    $this->artisan('app:create-admin')
        ->expectsQuestion('Admin full name', 'Weak Admin')
        ->expectsQuestion('Admin email address', 'weak@lemi.local')
        ->expectsQuestion('Admin password', 'short')
        ->expectsQuestion('Confirm admin password', 'short')
        ->assertExitCode(1);

    expect(User::query()->where('email', 'weak@lemi.local')->exists())->toBeFalse();
});

test('database seeder seeds local accounts idempotently and skips staging and production', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(3)
        ->and(User::query()->where('email', 'admin@lemi.local')->first()?->role)->toBe(UserRole::Admin)
        ->and(User::query()->where('email', 'staff@lemi.local')->first()?->role)->toBe(UserRole::Staff)
        ->and(User::query()->where('email', 'user@lemi.local')->first()?->role)->toBe(UserRole::User);

    foreach (['staging', 'production'] as $environment) {
        User::query()->delete();

        app()->detectEnvironment(fn () => $environment);

        try {
            (new DatabaseSeeder)->run();
            expect(User::query()->count())->toBe(0);
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }
});
