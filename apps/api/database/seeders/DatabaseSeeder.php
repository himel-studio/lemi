<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $accounts = [
            [
                'name' => 'Admin',
                'email' => 'admin@lemi.local',
                'role' => UserRole::Admin,
            ],
            [
                'name' => 'Staff',
                'email' => 'staff@lemi.local',
                'role' => UserRole::Staff,
            ],
            [
                'name' => 'User',
                'email' => 'user@lemi.local',
                'role' => UserRole::User,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->firstOrNew([
                'email' => $account['email'],
            ]);

            if (! $user->exists) {
                $user->forceFill([
                    'name' => $account['name'],
                    'password' => Hash::make((string) env('SEED_DEMO_PASSWORD', 'Password1234!')),
                    'role' => $account['role'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();
            }
        }
    }
}
