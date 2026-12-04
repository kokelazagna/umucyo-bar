<?php

namespace App\Http\Controllers\Platform;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\PlatformAdmin;
use App\Services\AuditLogger;
use App\Support\Auth\LoginThrottle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * SUPER_ADMIN login on the separate `platform` guard (P-017). Never touches a
 * tenant context; audited as platform events (organization NULL, user NULL;
 * the admin id is in `details` because audit_logs.user_id references users).
 */
class PlatformSessionController
{
    private const FAILED = 'Invalid username or password.';

    public function __construct(private AuditLogger $audit) {}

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
        Auth::guard('platform')->login($admin);
        $request->session()->regenerateToken();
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
