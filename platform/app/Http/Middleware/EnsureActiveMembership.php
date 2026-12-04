<?php

namespace App\Http\Middleware;

use App\Enums\ActiveStatus;
use App\Models\Membership;
use App\Support\Tenancy\CurrentMembership;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-checks on every request (legacy sync_login + require_active_organization):
 * - the user is active (a deactivated user is logged out: 403);
 * - the session's selected membership belongs to the user, is active and its
 *   organization is active (otherwise 403).
 *
 * The membership comes ONLY from the server session (`membership_id`, set at
 * login or by an explicit switch), never from request input (CLAUDE.md §7).
 * Runs after `auth:sanctum`; the user row is re-read from the DB every request.
 */
class EnsureActiveMembership
{
    public const SESSION_KEY = 'membership_id';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if ($user->status !== ActiveStatus::Active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'Your account is inactive.'], 403);
        }

        $id = $request->session()->get(self::SESSION_KEY);
        $membership = $id === null ? null : Membership::forUser($user)->with(['organization', 'role'])->find($id);

        if ($membership === null) {
            return response()->json(['message' => 'No organization is selected.'], 403);
        }

        if (! $membership->isUsable()) {
            $request->session()->forget(self::SESSION_KEY);

            return response()->json(['message' => 'This organization or membership is suspended.'], 403);
        }

        CurrentMembership::current()->set($membership);

        return $next($request);
    }
}
