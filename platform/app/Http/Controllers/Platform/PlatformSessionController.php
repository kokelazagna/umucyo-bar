<?php

namespace App\Http\Controllers\Platform;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\PlatformAdmin;
use App\Services\AuditLogger;
use App\Support\Auth\LoginThrottle;
use App\Support\Auth\PlatformPasswordCheck;
use App\Support\Auth\SecondFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * SUPER_ADMIN login on the separate `platform` guard (P-017). Never touches a
 * tenant context; audited as platform events (organization NULL, user NULL;
 * the admin id is in `details` because audit_logs.user_id references users).
 * With an authenticator app (D-120) the password alone signs nobody in: login() answers `second_factor`
 * and challenge() finishes the sign-in with a code, within five minutes in the same session.
 */
class PlatformSessionController
{
    private const FAILED = 'Invalid username or password.';

    private const PENDING = 'platform_second_factor';

    private const PENDING_SECONDS = 300;

    public const EXPIRED = 'Go back and enter your password again.';

    public function __construct(private AuditLogger $audit, private SecondFactor $secondFactor) {}

    public function login(LoginRequest $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json(['message' => 'A first-party session cookie is required.'], 403);
        }

        $throttle = new LoginThrottle('platform-login', 3);
        if ($throttle->tooManyAttempts($request)) {
            return response()->json(['message' => 'Too many login attempts. Try again later.'], 429)
                ->header('Retry-After', (string) $throttle->availableIn($request));
        }

        $login = (string) $request->input('login');
        $admin = PlatformAdmin::query()->where('username', $login)->orWhere('email', $login)->first();

        if ($admin === null || ! $admin->isActive() || ! password_verify((string) $request->input('password'), $admin->password_hash)) {
            $throttle->hit($request);
            $this->audit->record('platform_login_failed', details: 'username: '.$login);

            return response()->json(['message' => self::FAILED], 422);
        }

        $throttle->clear($request);
        if ($this->secondFactor->enabled($admin)) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING, ['id' => $admin->id, 'at' => now()->getTimestamp()]);
            PlatformPasswordCheck::store($request->session(), $admin);

            return response()->json(['second_factor' => true]);
        }

        return $this->signIn($request, $admin);
    }

    public function challenge(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $pending = $request->hasSession() ? $request->session()->get(self::PENDING) : null;
        $admin = is_array($pending) && now()->getTimestamp() - $pending['at'] <= self::PENDING_SECONDS
            ? PlatformAdmin::query()->find($pending['id']) : null;
        if ($admin === null || ! $admin->isActive() || ! PlatformPasswordCheck::passes($request->session(), $admin)) {
            throw ValidationException::withMessages(['code' => [self::EXPIRED]]);
        }
        if (! $this->secondFactor->verify($admin, $code)) {
            $this->audit->record('platform_login_failed', details: 'wrong code; platform_admin_id: '.$admin->id);
            throw ValidationException::withMessages(['code' => [SecondFactor::WRONG]]);
        }
        $request->session()->forget(self::PENDING);

        return $this->signIn($request, $admin);
    }

    private function signIn(Request $request, PlatformAdmin $admin): JsonResponse
    {
        Auth::guard('platform')->login($admin);
        $request->session()->regenerateToken();
        PlatformPasswordCheck::store($request->session(), $admin);
        $admin->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('platform_login', details: 'platform_admin_id: '.$admin->id);

        return response()->json(self::payload($admin));
    }

    public function me(): JsonResponse
    {
        return response()->json(self::payload(Auth::guard('platform')->user()));
    }

    public function logout(Request $request): Response
    {
        $this->audit->record('platform_logout', details: 'platform_admin_id: '.Auth::guard('platform')->id());
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private static function payload(PlatformAdmin $admin): array
    {
        return ['platform_admin' => ['id' => $admin->id, 'full_name' => $admin->full_name, 'username' => $admin->username, 'email' => $admin->email]];
    }
}
