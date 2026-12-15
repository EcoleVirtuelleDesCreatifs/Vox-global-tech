<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** www.voxtechglobal.com/… → voxtechglobal.com/… (301), pour n'avoir qu'une seule adresse par page. */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($host !== '' && $request->isMethodSafe() && strcasecmp($request->getHost(), 'www.'.$host) === 0) {
            return redirect()->away(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
