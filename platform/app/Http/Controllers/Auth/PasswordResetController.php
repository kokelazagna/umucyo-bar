<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ActiveStatus;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use App\Services\AuditLogger;
use App\Support\Admin\UserRules;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * B13 G1 (D-056): self-service password recovery by e-mail.
 * - forgot: always the same answer (no account enumeration), throttled per
 *   IP and e-mail; a link is sent only to an active user with that e-mail;
 *   one live token per e-mail (a new request replaces the old one);
 * - reset: the token is stored as SHA-256, compared in constant time, expires
 *   after `auth.passwords.users.expire` minutes and works once. The new bcrypt
 *   hash changes the session password check (Sanctum AuthenticateSession), so
 *   every other session of the user ends. Audit `password_reset_self`.
 * Accounts without an e-mail keep the owner reset (B11 users/{id}).
 */
class PasswordResetController
{
    public const SENT = 'If an active account uses this e-mail, we have sent a link to reset the password. Check your inbox.';

    public const INVALID = 'This reset link is invalid or has expired. Ask for a new one.';

    public function __construct(private readonly AuditLogger $audit) {}

    public function forgot(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->input('email', '')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            throw ValidationException::withMessages(['email' => ['Email address is not valid.']]);
        }

        $user = User::query()->where('email', $email)->first();
        if ($user !== null && $user->status === ActiveStatus::Active) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->upsert(
                [['email' => $email, 'token' => hash('sha256', $token), 'created_at' => now()]], ['email'], ['token', 'created_at']);
            Notification::route('mail', $email)->notify(new PasswordResetLink($token, $email, (string) $user->full_name));
            TenantContext::current()->runFor((int) $user->organization_id,
                fn () => $this->audit->record('password_reset_requested', $user->id, 'user', $user->id, $user->username));
        }

        return response()->json(['message' => self::SENT]);
    }

    public function reset(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->input('email', '')));
        $token = (string) $request->input('token', '');
        $password = is_string($request->input('password')) ? $request->input('password') : '';
        $password2 = is_string($request->input('password_confirmation')) ? $request->input('password_confirmation') : '';

        if (strlen($password) < 8 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
            throw ValidationException::withMessages(['password' => [UserRules::PASSWORD]]);
        }
        if ($password !== $password2) {
            throw ValidationException::withMessages(['password' => [UserRules::MISMATCH]]);
        }

        $user = DB::transaction(function () use ($email, $token, $password) {
            $row = DB::table('password_reset_tokens')->where('email', $email)->lockForUpdate()->first();
            $expired = $row === null || $row->created_at === null
                || now()->subMinutes((int) config('auth.passwords.users.expire'))->greaterThan($row->created_at);
            if ($expired || $token === '' || ! hash_equals((string) $row->token, hash('sha256', $token))) {
                return null;
            }
            DB::table('password_reset_tokens')->where('email', $email)->delete(); // used once

            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user === null || $user->status !== ActiveStatus::Active) {
                return null;
            }
            $user->forceFill(['password_hash' => password_hash($password, PASSWORD_BCRYPT)])->save();
            TenantContext::current()->runFor((int) $user->organization_id,
                fn () => $this->audit->record('password_reset_self', $user->id, 'user', $user->id, $user->username));

            return $user;
        });

        if ($user === null) {
            throw ValidationException::withMessages(['token' => [self::INVALID]]);
        }

        return response()->json(['message' => 'Your password has been changed. You can now sign in.']);
    }
}
