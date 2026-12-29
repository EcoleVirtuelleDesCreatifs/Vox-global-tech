<?php

use App\Http\Middleware\CachePublicPage;
use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\EnsureActiveStaff;
use App\Http\Middleware\ScalarQuery;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SiteMaintenance;
use App\Http\Middleware\TrackPageView;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CanonicalHost::class);
        $middleware->web(append: [SecurityHeaders::class], prepend: [ScalarQuery::class]);
        $middleware->alias(['track' => TrackPageView::class, 'pagecache' => CachePublicPage::class, 'staff' => EnsureActiveStaff::class, 'maintenance' => SiteMaintenance::class]);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
        $middleware->validateCsrfTokens(except: ['collect', 'pub/vue', 'newsletter/desabonner/*', 'webhooks/chariow', 'webhooks/xpaye']);
        // X-Forwarded-Host n'est pas accepté : il permettrait de falsifier les liens envoyés par e-mail
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['desk_key', 'chariow_key', 'chariow_secret', 'xpaye_key', 'xpaye_secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
