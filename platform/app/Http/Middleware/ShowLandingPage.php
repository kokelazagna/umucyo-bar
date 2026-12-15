<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * D-123: `/` is the public landing page for guests and the dashboard for signed-in members. Runs before `auth`.
 * While `landing.enabled` is off, a guest is sent to the sign-in page as before.
 */
class ShowLandingPage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('landing.enabled') && Auth::guard('web')->guest()) {
            return response()->view('landing.index');
        }

        return $next($request);
    }
}
