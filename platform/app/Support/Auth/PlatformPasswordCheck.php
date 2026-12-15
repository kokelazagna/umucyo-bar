<?php

namespace App\Support\Auth;

use App\Models\PlatformAdmin;
use Illuminate\Contracts\Session\Session;

/**
 * Ties a platform session to the administrator's current password (D-119), so changing the password
 * ends the other platform sessions. Sanctum's AuthenticateSession covers the `web` guard only. The
 * session keeps a keyed digest, never the password hash.
 */
final class PlatformPasswordCheck
{
    private const KEY = 'platform_password_check';

    public static function store(Session $session, PlatformAdmin $admin): void
    {
        $session->put(self::KEY, self::digest($admin));
    }

    /** A session opened before this check existed is adopted on its first request. */
    public static function passes(Session $session, PlatformAdmin $admin): bool
    {
        $stored = $session->get(self::KEY);
        if (! is_string($stored)) {
            self::store($session, $admin);

            return true;
        }

        return hash_equals($stored, self::digest($admin));
    }

    private static function digest(PlatformAdmin $admin): string
    {
        return hash_hmac('sha256', $admin->id.'|'.$admin->password_hash, (string) config('app.key'));
    }
}
