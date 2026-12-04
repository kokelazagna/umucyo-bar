<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A disabled SUPER_ADMIN is logged out on the next request (P-017). Runs after auth:platform. */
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

        return $next($request);
    }
}
