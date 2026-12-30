<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('auth_version')->default(1);
            $table->unsignedBigInteger('password_version')->default(1);
            $table->unsignedBigInteger('two_factor_version')->default(0);
            $table->unsignedBigInteger('two_factor_last_timestep')->nullable();
            $table->unsignedBigInteger('recovery_codes_version')->default(0);
        });

        Schema::table('user_invitations', function (Blueprint $table): void {
            $table->string('pending_email')->nullable();
        });

        $seenEmails = [];

        DB::table('user_invitations')
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'email'])
            ->each(function (object $invitation) use (&$seenEmails): void {
                $normalized = Str::lower(trim((string) $invitation->email));

                if ($normalized === '' || isset($seenEmails[$normalized])) {
                    return;
                }

                $seenEmails[$normalized] = true;

                DB::table('user_invitations')
                    ->where('id', $invitation->id)
                    ->update(['pending_email' => $normalized]);
            });

        Schema::table('user_invitations', function (Blueprint $table): void {
            $table->unique('pending_email');
        });

        $existingTokens = Schema::hasTable('password_reset_tokens')
            ? DB::table('password_reset_tokens')->get(['email', 'token', 'created_at'])->all()
            : [];

        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('password_version')->nullable();
            $table->unsignedBigInteger('auth_version')->nullable();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('expires_at')->nullable();
        });

        if ($existingTokens !== []) {
            $rows = array_map(static fn (object $row): array => [
                'email' => (string) $row->email,
                'user_id' => null,
                'password_version' => null,
                'auth_version' => null,
                'token' => (string) $row->token,
                'created_at' => $row->created_at,
                'expires_at' => null,
            ], $existingTokens);

            DB::table('password_reset_tokens')->insert($rows);
        }

        if (Schema::hasTable('cache') && ! Schema::hasIndex('cache', ['expiration']) && ! Schema::hasIndex('cache', 'cache_expiration_index')) {
            Schema::table('cache', function (Blueprint $table): void {
                $table->index('expiration', 'cache_expiration_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cache') && Schema::hasIndex('cache', 'cache_expiration_index')) {
            Schema::table('cache', function (Blueprint $table): void {
                $table->dropIndex('cache_expiration_index');
            });
        }

        $existingTokens = Schema::hasTable('password_reset_tokens')
            ? DB::table('password_reset_tokens')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['email', 'token', 'created_at'])
                ->unique('email')
                ->values()
                ->all()
            : [];

        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        if ($existingTokens !== []) {
            $rows = array_map(static fn (object $row): array => [
                'email' => (string) $row->email,
                'token' => (string) $row->token,
                'created_at' => $row->created_at,
            ], $existingTokens);

            DB::table('password_reset_tokens')->insert($rows);
        }

        Schema::table('user_invitations', function (Blueprint $table): void {
            $table->dropUnique(['pending_email']);
            $table->dropColumn('pending_email');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'auth_version',
                'password_version',
                'two_factor_version',
                'two_factor_last_timestep',
                'recovery_codes_version',
            ]);
        });
    }
};
