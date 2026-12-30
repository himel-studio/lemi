<?php

use App\Http\Middleware\SuppressSessionCookieOnCsrfFailure;
use App\Models\User;
use App\Support\SecurityConfigValidator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

uses(RefreshDatabase::class);

function withTemporaryEnvironment(array $overrides, callable $callback): void
{
    $originalEnv = [];
    $originalServer = [];
    $originalGetenv = [];

    foreach (array_keys($overrides) as $key) {
        $originalEnv[$key] = array_key_exists($key, $_ENV) ? $_ENV[$key] : null;
        $originalServer[$key] = array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null;
        $originalGetenv[$key] = getenv($key);
    }

    try {
        foreach ($overrides as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        $callback();
    } finally {
        foreach (array_keys($overrides) as $key) {
            if ($originalEnv[$key] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $originalEnv[$key];
            }

            if ($originalServer[$key] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $originalServer[$key];
            }

            if ($originalGetenv[$key] === false) {
                putenv($key);
            } else {
                putenv("{$key}={$originalGetenv[$key]}");
            }
        }
    }
}

test('security config validator allows default frontend url in testing and local environments', function () {
    $originalFrontendUrl = config('app.frontend_url');

    try {
        config(['app.frontend_url' => 'http://localhost:3000/']);
        expect(SecurityConfigValidator::frontendUrl())->toBe('http://localhost:3000');

        app()->detectEnvironment(fn () => 'local');
        config(['app.frontend_url' => null]);
        expect(SecurityConfigValidator::frontendUrl())->toBe('http://localhost:3000');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        config(['app.frontend_url' => $originalFrontendUrl]);
    }
});

test('security config validator validates frontend url strictly outside local and testing', function () {
    $originalFrontendUrl = config('app.frontend_url');
    $invalidUrls = [
        null,
        '',
        '   ',
        'http://app.example.com',
        'https://localhost',
        'https://localhost:3000',
        'https://127.0.0.1',
        'https://[::1]',
        'https://sub.localhost',
        'not-a-valid-url',
    ];

    try {
        foreach (['production', 'staging'] as $environment) {
            app()->detectEnvironment(fn () => $environment);

            foreach ($invalidUrls as $invalidUrl) {
                config(['app.frontend_url' => $invalidUrl]);
                expect(fn () => SecurityConfigValidator::frontendUrl())
                    ->toThrow(RuntimeException::class);
            }

            config(['app.frontend_url' => 'https://app.example.com/']);
            expect(SecurityConfigValidator::frontendUrl())->toBe('https://app.example.com');
        }
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        config(['app.frontend_url' => $originalFrontendUrl]);
    }
});

test('security config validator rejects log mailer and failover log outside local and testing', function () {
    $originalDefault = config('mail.default');
    $originalFailover = config('mail.mailers.failover.mailers');

    try {
        config([
            'mail.default' => 'log',
            'mail.mailers.failover.mailers' => ['smtp', 'log'],
        ]);
        SecurityConfigValidator::validateMailConfig();

        foreach (['production', 'staging'] as $environment) {
            app()->detectEnvironment(fn () => $environment);

            config(['mail.default' => 'log']);
            expect(fn () => SecurityConfigValidator::validateMailConfig())
                ->toThrow(RuntimeException::class);

            config([
                'mail.default' => 'failover',
                'mail.mailers.failover.mailers' => ['smtp', 'log'],
            ]);
            expect(fn () => SecurityConfigValidator::validateMailConfig())
                ->toThrow(RuntimeException::class);

            config([
                'mail.default' => 'failover',
                'mail.mailers.failover.mailers' => ['smtp'],
            ]);
            SecurityConfigValidator::validateMailConfig();

            config(['mail.default' => 'smtp']);
            SecurityConfigValidator::validateMailConfig();
        }
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        config([
            'mail.default' => $originalDefault,
            'mail.mailers.failover.mailers' => $originalFailover,
        ]);
    }
});

test('database seeder skips staging and production environments', function () {
    foreach (['staging', 'production'] as $environment) {
        app()->detectEnvironment(fn () => $environment);

        try {
            (new DatabaseSeeder)->run();
            expect(User::query()->count())->toBe(0);
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }
});

test('suppress session cookie middleware strips session cookie on 419 and preserves it on 200', function () {
    $originalCookieName = config('session.cookie');
    config(['session.cookie' => 'lemi-session']);

    try {
        $middleware = new SuppressSessionCookieOnCsrfFailure;
        $request = Request::create('/api/test', 'POST');

        $csrfFailureWithCookieObjects = $middleware->handle($request, function (): Response {
            $response = new Response('', 419);
            $response->headers->setCookie(Cookie::create('lemi-session', 'session-value', 0, '/'));
            $response->headers->setCookie(Cookie::create('other-cookie', 'other-value', 0, '/'));

            return $response;
        });

        $cookieNamesOn419 = array_map(
            static fn (Cookie $cookie): string => $cookie->getName(),
            $csrfFailureWithCookieObjects->headers->getCookies(),
        );
        expect($cookieNamesOn419)->not->toContain('lemi-session')
            ->and($cookieNamesOn419)->toContain('other-cookie');

        $csrfFailureWithRawHeaders = $middleware->handle($request, function (): Response {
            $response = new Response('', 419);
            $response->headers->set('Set-Cookie', 'lemi-session=raw-value; Path=/; HttpOnly', false);
            $response->headers->set('Set-Cookie', 'keep-cookie=1; Path=/', false);

            return $response;
        });

        $rawHeadersOn419 = $csrfFailureWithRawHeaders->headers->all('set-cookie');
        expect(array_filter($rawHeadersOn419, static fn (string $h): bool => str_starts_with($h, 'lemi-session=')))
            ->toBeEmpty()
            ->and(array_filter($rawHeadersOn419, static fn (string $h): bool => str_starts_with($h, 'keep-cookie=')))
            ->not->toBeEmpty();

        $okResponse = $middleware->handle($request, function (): Response {
            $response = new Response('', 200);
            $response->headers->setCookie(Cookie::create('lemi-session', 'session-value', 0, '/'));

            return $response;
        });

        $cookieNamesOn200 = array_map(
            static fn (Cookie $cookie): string => $cookie->getName(),
            $okResponse->headers->getCookies(),
        );
        expect($cookieNamesOn200)->toContain('lemi-session');
    } finally {
        config(['session.cookie' => $originalCookieName]);
    }
});

test('config defaults fail closed when APP_ENV is unset, production, or staging', function () {
    foreach ([null, 'production', 'staging'] as $appEnv) {
        withTemporaryEnvironment([
            'APP_ENV' => $appEnv,
            'FRONTEND_URL' => null,
            'DB_SSLMODE' => null,
            'DB_SSLROOTCERT' => null,
            'MAIL_MAILER' => null,
            'SESSION_SECURE_COOKIE' => null,
        ], function (): void {
            $appConfig = require base_path('config/app.php');
            $databaseConfig = require base_path('config/database.php');
            $mailConfig = require base_path('config/mail.php');
            $sessionConfig = require base_path('config/session.php');

            expect($appConfig['frontend_url'])->toBeNull()
                ->and($databaseConfig['connections']['pgsql']['sslmode'])->toBe('verify-full')
                ->and(array_key_exists('sslrootcert', $databaseConfig['connections']['pgsql']))->toBeTrue()
                ->and($databaseConfig['connections']['pgsql']['sslrootcert'])->toBeNull()
                ->and($mailConfig['default'])->toBe('smtp')
                ->and($mailConfig['mailers']['failover']['mailers'])->toBe(['smtp'])
                ->and($sessionConfig['secure'])->toBeTrue();
        });
    }

    withTemporaryEnvironment([
        'APP_ENV' => 'local',
        'FRONTEND_URL' => null,
        'DB_SSLMODE' => null,
        'DB_SSLROOTCERT' => null,
        'MAIL_MAILER' => null,
        'SESSION_SECURE_COOKIE' => null,
    ], function (): void {
        $appConfig = require base_path('config/app.php');
        $databaseConfig = require base_path('config/database.php');
        $mailConfig = require base_path('config/mail.php');
        $sessionConfig = require base_path('config/session.php');

        expect($appConfig['frontend_url'])->toBe('http://localhost:3000')
            ->and($databaseConfig['connections']['pgsql']['sslmode'])->toBe('prefer')
            ->and($mailConfig['default'])->toBe('log')
            ->and($sessionConfig['secure'])->toBeFalse();
    });
});

test('scheduled database cache pruning deletes expired rows and preserves active rows', function () {
    $originalCacheDefault = config('cache.default');
    $originalCacheConnection = config('cache.stores.database.connection');
    $originalCacheTable = config('cache.stores.database.table');

    config([
        'cache.default' => 'database',
        'cache.stores.database.connection' => null,
        'cache.stores.database.table' => 'cache',
    ]);

    try {
        DB::table('cache')->insert([
            [
                'key' => 'expired-entry',
                'value' => 'old',
                'expiration' => time() - 60,
            ],
            [
                'key' => 'active-entry',
                'value' => 'fresh',
                'expiration' => time() + 600,
            ],
        ]);

        $schedule = app(ConsoleSchedule::class);
        $event = collect($schedule->events())->first(
            static fn ($item): bool => $item->description === 'cache:prune-expired-database-entries',
        );

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('*/15 * * * *');

        $event->run(app());

        expect(DB::table('cache')->where('key', 'expired-entry')->exists())->toBeFalse()
            ->and(DB::table('cache')->where('key', 'active-entry')->exists())->toBeTrue();
    } finally {
        config([
            'cache.default' => $originalCacheDefault,
            'cache.stores.database.connection' => $originalCacheConnection,
            'cache.stores.database.table' => $originalCacheTable,
        ]);
    }
});
