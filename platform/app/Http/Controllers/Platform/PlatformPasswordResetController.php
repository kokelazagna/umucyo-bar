<?php

namespace App\Http\Controllers\Platform;

use App\Models\PlatformAdmin;
use App\Models\PlatformPasswordReset;
use App\Notifications\PlatformSecurityMail;
use App\Services\AuditLogger;
use App\Support\Auth\SecondFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * D-120: password recovery of a platform administrator in two steps: the e-mailed link AND a code from the
 * authenticator app (or a backup code). "Forgot" always gives the same answer (no account enumeration) and the mail
 * goes out after it. One live token per administrator, SHA-256 at rest, MINUTES long, used once. An account without
 * an authenticator app gets no link; the operator command `umucyo:platform-admin:recover` remains. The new hash
 * ends every open session (PlatformPasswordCheck).
 */
class PlatformPasswordResetController
{
    public const MINUTES = 30;

    public const SENT = 'If a platform account uses this e-mail, we have sent instructions to it. Check your inbox.';

    public const INVALID = 'This reset link is invalid or has expired. Ask for a new one.';

    public function __construct(private readonly AuditLogger $audit, private readonly SecondFactor $secondFactor) {}

    public function forgot(Request $request): JsonResponse
    {
        $data = Validator::make($request->only('email'), ['email' => ['required', 'string', 'email', 'max:120']])->validate();
        $email = Str::lower(trim($data['email']));
        defer(fn () => $this->send($email));

        return response()->json(['message' => self::SENT]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = Validator::make($request->only(['email', 'token', 'code', 'password', 'password_confirmation']), [
            'email' => ['required', 'string', 'max:120'],
            'token' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ])->validate();

        $admin = PlatformAdmin::query()->where('email', Str::lower(trim($data['email'])))->first();
        if ($admin === null || ! $admin->isActive() || ! $this->live($admin, $data['token'])) {
            throw ValidationException::withMessages(['token' => [self::INVALID]]);
        }
        // Outside the transaction below, so a used code stays used whatever happens next.
        if (! $this->secondFactor->enabled($admin) || ! $this->secondFactor->verify($admin, $data['code'])) {
            throw ValidationException::withMessages(['code' => [SecondFactor::WRONG]]);
        }

        $changed = DB::transaction(function () use ($admin, $data) {
            $locked = PlatformAdmin::query()->whereKey($admin->id)->lockForUpdate()->first();
            if (! $locked->isActive() || ! $this->live($locked, $data['token'])) {
                return false;
            }
            PlatformPasswordReset::query()->whereKey($locked->id)->delete(); // used once
            $locked->forceFill(['password_hash' => password_hash($data['password'], PASSWORD_BCRYPT)])->save();
            $this->record('platform_password_reset', $locked);

            return true;
        });
        if (! $changed) {
            throw ValidationException::withMessages(['token' => [self::INVALID]]);
        }
        defer(fn () => Notification::route('mail', $admin->email)->notify(PlatformSecurityMail::changed($admin->full_name)));

        return response()->json(['message' => 'Your password has been changed. You can now sign in.']);
    }

    /** Runs after the response, so the answer takes the same time whether or not the account exists. */
    private function send(string $email): void
    {
        $admin = PlatformAdmin::query()->where('email', $email)->first();
        if ($admin === null || ! $admin->isActive()) {
            return;
        }
        $mail = PlatformSecurityMail::unavailable($admin->full_name);
        if ($this->secondFactor->enabled($admin)) {
            $token = Str::random(64);
            $row = PlatformPasswordReset::query()->find($admin->id) ?? (new PlatformPasswordReset)->forceFill(['platform_admin_id' => $admin->id]);
            $row->forceFill(['token_hash' => hash('sha256', $token), 'created_at' => now()])->save();
            $mail = PlatformSecurityMail::resetLink($admin->full_name,
                route('web.platform.password.reset', ['token' => $token, 'email' => $admin->email]));
        }
        $this->record('platform_password_reset_requested', $admin);
        Notification::route('mail', $admin->email)->notify($mail);
    }

    private function live(PlatformAdmin $admin, string $token): bool
    {
        $row = PlatformPasswordReset::query()->find($admin->id);

        return $row !== null && $row->created_at->greaterThan(now()->subMinutes(self::MINUTES))
            && hash_equals((string) $row->token_hash, hash('sha256', $token));
    }

    private function record(string $action, PlatformAdmin $admin): void
    {
        $this->audit->record($action, null, 'platform_admin', $admin->id, $admin->username.'; platform_admin_id: '.$admin->id);
    }
}
