<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventApiIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->is('api/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            // Multiple CSP policies are enforced together; preserve download sandbox restrictions.
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'none'; object-src 'none'", false);
            if (config('app.env') === 'production' && str_starts_with((string) config('app.url'), 'https://')) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            }
            $sensitive = $request->headers->has('Authorization') || $request->cookie('sip_session')
                || count($response->headers->getCookies()) > 0
                || ! $request->isMethodSafe();
            if ($sensitive && ! $response->headers->hasCacheControlDirective('no-store')) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }
        }

        return $response;
    }
}
