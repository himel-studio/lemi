<?php

namespace App\Support;

use RuntimeException;

class SecurityConfigValidator
{
    public static function frontendUrl(): string
    {
        if (app()->environment(['local', 'testing'])) {
            $url = config('app.frontend_url', 'http://localhost:3000');

            return rtrim(is_string($url) && trim($url) !== '' ? trim($url) : 'http://localhost:3000', '/');
        }

        $url = config('app.frontend_url');

        if (! is_string($url) || trim($url) === '') {
            throw new RuntimeException('FRONTEND_URL must be configured as a valid HTTPS URL.');
        }

        $trimmedUrl = trim($url);
        $parsed = parse_url($trimmedUrl);

        if (! is_array($parsed)) {
            throw new RuntimeException('FRONTEND_URL must be a valid HTTPS URL.');
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = $parsed['host'] ?? null;

        if ($scheme !== 'https' || ! is_string($host) || $host === '') {
            throw new RuntimeException('FRONTEND_URL must use https with a non-empty host.');
        }

        $normalizedHost = rtrim(strtolower($host), '.');

        if (
            in_array($normalizedHost, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($normalizedHost, '.localhost')
            || preg_match('/^127\.\d{1,3}\.\d{1,3}\.\d{1,3}$/', $normalizedHost) === 1
        ) {
            throw new RuntimeException('FRONTEND_URL cannot use a loopback host.');
        }

        return rtrim($trimmedUrl, '/');
    }

    public static function validateMailConfig(): void
    {
        if (app()->environment(['local', 'testing'])) {
            return;
        }

        $defaultMailer = config('mail.default');

        if ($defaultMailer === 'log') {
            throw new RuntimeException('MAIL_MAILER cannot be set to log outside local and testing environments.');
        }

        if ($defaultMailer === 'failover') {
            $failoverMailers = config('mail.mailers.failover.mailers', []);

            if (is_array($failoverMailers) && in_array('log', $failoverMailers, true)) {
                throw new RuntimeException('Failover mail configuration cannot include log outside local and testing environments.');
            }
        }
    }
}
