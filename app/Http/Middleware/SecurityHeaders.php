<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self'; media-src 'self' https:; frame-src 'self'".($request->attributes->get('vox.frames') ? ' https:' : '')."; frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'");
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($request->is('admin', 'admin/*')) {
            $h->set('X-Robots-Tag', 'noindex, nofollow');
            $h->set('Cache-Control', 'no-store, private');
        }
        // Le cache de l'hébergeur gardait l'accueil malgré « private », cookies de session compris :
        // les visiteurs suivants partageaient la même session et voyaient une page périmée.
        if (str_contains((string) $h->get('Content-Type', 'text/html'), 'text/html')) {
            $h->set('Cache-Control', 'no-store, private');
            $h->set('X-Accel-Expires', '0');
        }

        return $response;
    }
}
