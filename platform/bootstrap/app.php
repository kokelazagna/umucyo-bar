<?php

use App\Http\Middleware\EnsureActiveMembership;
use App\Http\Middleware\EnsureActivePlatformAdmin;
use App\Http\Middleware\LegacyCsrfField;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTenantContext;
use App\Http\Middleware\ShowLandingPage;
use App\Support\View\Shell;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1', // D-020: versioned JSON API
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // D-020: Sanctum with secure session cookies for the first-party frontend.
        $middleware->statefulApi();
        // 60 requests/minute per user or IP on /api/v1 (limiter in AppServiceProvider).
        $middleware->throttleApi();
        // D-123: the landing page is decided before `auth` sends a guest to the sign-in page.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ShowLandingPage::class);
        // Security headers on every response.
        $middleware->append(SecurityHeaders::class);
        // B10 P-046: the offline client's `_csrf` body field (sync push only) feeds the CSRF check.
        $middleware->append(LegacyCsrfField::class);
        // B3: tenant endpoints = active membership + tenant context (session only).
        $middleware->appendToGroup('tenant', [EnsureActiveMembership::class, SetTenantContext::class]);
        $middleware->alias(['platform.active' => EnsureActivePlatformAdmin::class]);
        // The API answers unauthenticated requests with a 401 JSON (no redirect).
        // F1: a browser page sends a guest to the sign-in page, keeping a same-origin
        // return path; a signed-in member opening a guest page goes home.
        // F6b: the platform console has its own sign-in page (/platform/login), never the tenant one.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('api/*') || $request->expectsJson() => null,
            $request->is('platform', 'platform/*') => route('web.platform.login'),
            default => route('login', ['return' => Shell::safeReturn($request->getRequestUri())]),
        });
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API always answers JSON, whatever the client's Accept header.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
