<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Site public : ignore les paramètres d'URL en tableau (?q[]=…), qui provoquaient des erreurs 500. */
class ScalarQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin', 'admin/*')) {
            $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        }

        return $next($request);
    }
}
