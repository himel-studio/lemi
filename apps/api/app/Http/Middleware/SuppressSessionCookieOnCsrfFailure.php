<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SuppressSessionCookieOnCsrfFailure
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 419) {
            return $response;
        }

        $cookieName = (string) config('session.cookie');

        if ($cookieName === '') {
            return $response;
        }

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $response->headers->removeCookie(
                    $cookie->getName(),
                    $cookie->getPath(),
                    $cookie->getDomain(),
                );
            }
        }

        $remainingHeaders = [];
        $hadRawSessionCookie = false;

        foreach ($response->headers->all('set-cookie') as $header) {
            if (is_string($header) && str_starts_with(ltrim($header), $cookieName.'=')) {
                $hadRawSessionCookie = true;

                continue;
            }

            if (is_string($header)) {
                $remainingHeaders[] = $header;
            }
        }

        if ($hadRawSessionCookie) {
            $response->headers->remove('set-cookie');

            foreach ($remainingHeaders as $header) {
                $response->headers->set('Set-Cookie', $header, false);
            }
        }

        return $response;
    }
}
