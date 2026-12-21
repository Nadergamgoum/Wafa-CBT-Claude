<?php

use App\Http\Middleware\HandleRedirects;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\PortalContext;
use App\Http\Middleware\PortalFeatureLive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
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
        $middleware->alias(['locale' => SetLocale::class, 'portal' => PortalContext::class, 'portal.feature' => PortalFeatureLive::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('client', 'client/*') ? route('client.login') : '/admin/login');
        // Global (not only the web group): legacy URLs such as /wp-login.php or /portfolio/a/b match no route.
        $middleware->prepend([SecurityHeaders::class, HandleRedirects::class]);
        $middleware->web(append: [MaintenanceMode::class]);
        // The analytics beacon is anonymous, rate-limited and writes no user data.
        $middleware->validateCsrfTokens(except: ['t']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
