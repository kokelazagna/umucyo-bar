<?php

namespace App\Http\Middleware;

use App\Support\Auth\PlatformPasswordCheck;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled SUPER_ADMIN is logged out on the next request (P-017), and so is a session opened with an
 * earlier password (D-119). Runs after auth:platform.
 */
class EnsureActivePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('platform')->user();
        if ($admin === null) {
            abort(401);
        }

        if (! $admin->isActive()) {
            Auth::guard('platform')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'This platform account is disabled.'], 403);
        }

        if (! PlatformPasswordCheck::passes($request->session(), $admin)) {
            Auth::guard('platform')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new AuthenticationException('Unauthenticated.', ['platform']);
        }

        return $next($request);
    }
}
