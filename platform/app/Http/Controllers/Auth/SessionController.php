<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ActiveStatus;
use App\Http\Middleware\EnsureActiveMembership;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Membership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Auth\LoginThrottle;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Tenant login with the Sanctum session cookie (D-020), ported from legacy
 * login_user()/auth_login() (W1):
 * - username OR e-mail (both globally unique, D-013);
 * - legacy bcrypt hashes verified with password_verify(); no rehash (D-025);
 * - the user must be active and have an active membership in an active
 *   organization (legacy H4); every failure gives the same generic message;
 * - session regenerated; audit `login` / `login_failed` / `logout` as legacy.
 *
 * Deliberate difference: legacy looks users up in organization 1 only before a
 * context exists (find_user_by_username fallback); Laravel uses memberships.
 */
class SessionController
{
    private const FAILED = 'Invalid username or password.'; // legacy auth_login() message

    public function __construct(private AuditLogger $audit) {}

    private function throttle(): LoginThrottle
    {
        return new LoginThrottle('login', 5);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json(['message' => 'A first-party session cookie is required.'], 403);
        }

        $throttle = $this->throttle();
        if ($throttle->tooManyAttempts($request)) {
            return response()->json(['message' => 'Too many login attempts. Try again later.'], 429)
                ->header('Retry-After', (string) $throttle->availableIn($request));
        }

        $login = (string) $request->input('login');
        $user = User::query()->where('username', $login)->orWhere('email', $login)->first();
        $membership = null;

        if ($user !== null
            && $user->status === ActiveStatus::Active
            && password_verify((string) $request->input('password'), $user->password_hash)) {
            $membership = $this->defaultMembership($user);
        }

        if ($membership === null) {
            $throttle->hit($request);
            $this->audit->record('login_failed', details: 'username: '.$login); // platform event (no context)

            return response()->json(['message' => self::FAILED], 422);
        }

        $throttle->clear($request);

        return $this->start($request, $user, $membership);
    }

    /** Signs the user in to this membership (also used by self sign-up, D-123). */
    public function start(Request $request, User $user, Membership $membership): JsonResponse
    {
        Auth::guard('web')->login($user); // migrates (regenerates) the session id
        $request->session()->regenerateToken();
        $request->session()->put(EnsureActiveMembership::SESSION_KEY, $membership->id);

        $user->forceFill(['last_login_at' => now()])->save(); // legacy touch_last_login()
        TenantContext::current()->runFor($membership->organization_id, fn () => $this->audit->record('login', $user->id));

        return response()->json(SessionPayload::for($user, $membership));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(SessionPayload::for($request->user(), CurrentMembership::current()->get()));
    }

    /** Switch to another of the user's own active memberships (the only input-driven choice, validated server-side). */
    public function switchOrganization(Request $request): JsonResponse
    {
        $data = $request->validate(['membership_id' => ['required', 'integer']]);
        $user = $request->user();

        if ($user->status !== ActiveStatus::Active) {
            return response()->json(['message' => 'Your account is inactive.'], 403);
        }

        $membership = Membership::forUser($user)->with(['organization', 'role'])->find($data['membership_id']);
        if ($membership === null || ! $membership->isUsable()) {
            return response()->json(['message' => 'This organization is not available.'], 403);
        }

        $request->session()->migrate(true);
        $request->session()->regenerateToken();
        $request->session()->put(EnsureActiveMembership::SESSION_KEY, $membership->id);
        TenantContext::current()->runFor($membership->organization_id, fn () => $this->audit->record('organization_switched', $user->id, 'organization', $membership->organization_id));

        return response()->json(SessionPayload::for($user, $membership));
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $membership = Membership::forUser($user)->find($request->session()->get(EnsureActiveMembership::SESSION_KEY));

        if ($membership !== null) {
            TenantContext::current()->runFor($membership->organization_id, fn () => $this->audit->record('logout', $user->id));
        } else {
            $this->audit->record('logout', $user->id);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** The legacy default organization first, then any other usable membership. */
    private function defaultMembership(User $user): ?Membership
    {
        return Membership::forUser($user)
            ->with(['organization', 'role'])
            ->orderByRaw('organization_id = ? DESC', [$user->organization_id])
            ->orderBy('id')
            ->get()
            ->first(fn (Membership $m) => $m->isUsable());
    }
}
