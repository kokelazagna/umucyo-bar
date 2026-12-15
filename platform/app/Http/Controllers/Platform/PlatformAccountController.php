<?php

namespace App\Http\Controllers\Platform;

use App\Models\PlatformAdmin;
use App\Services\AuditLogger;
use App\Support\Auth\LoginThrottle;
use App\Support\Auth\PlatformPasswordCheck;
use App\Support\Auth\SecondFactor;
use App\Support\Auth\Totp;
use App\Support\Catalog\DatabaseErrors;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * D-119: the signed-in platform administrator's own account, with the rules of PlatformAdminController
 * (name, unique e-mail, password of at least 12 characters). The username is not self-service. The
 * account is always the session's own, never an id from the request. Audited as platform events.
 * D-120: the authenticator app and its backup codes; setting them up or changing them needs the password.
 */
class PlatformAccountController
{
    public const WRONG_PASSWORD = 'Your current password is not correct.';

    public function __construct(private readonly AuditLogger $audit, private readonly SecondFactor $secondFactor) {}

    public function update(Request $request): JsonResponse
    {
        $admin = $this->admin();
        $data = Validator::make($request->only(['full_name', 'email']), [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:120', Rule::unique('platform_admins', 'email')->ignore($admin->id)],
        ])->validate();

        try {
            DB::transaction(function () use ($admin, $data) {
                $admin->fill($data)->save();
                $this->record('platform_admin_profile_update', $admin);
            });
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['email' => ['This e-mail is already used by another administrator.']]);
            }
            throw $e;
        }

        return response()->json(['data' => ['id' => (int) $admin->id, 'full_name' => $admin->full_name,
            'username' => $admin->username, 'email' => $admin->email]]);
    }

    public function password(Request $request): JsonResponse
    {
        $admin = $this->admin();
        $data = Validator::make($request->only(['current_password', 'password', 'password_confirmation']), [
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', 'different:current_password'],
        ])->validate();
        $this->checkPassword($request, $admin);

        DB::transaction(function () use ($admin, $data) {
            $admin->forceFill(['password_hash' => password_hash($data['password'], PASSWORD_BCRYPT)])->save();
            $this->record('platform_admin_password_change', $admin);
        });
        // This session continues; every other platform session fails its password check.
        $request->session()->regenerate();
        PlatformPasswordCheck::store($request->session(), $admin);

        return response()->json(['message' => 'Your password has been changed. Your other sessions have been signed out.']);
    }

    /** Step 1: a new secret for the app. Nothing changes at sign-in until it is confirmed. */
    public function beginAuthenticator(Request $request): JsonResponse
    {
        $admin = $this->admin();
        $this->checkPassword($request, $admin);
        $secret = $this->secondFactor->begin($admin);

        return response()->json(['data' => ['secret' => $secret, 'uri' => Totp::uri($secret, $admin->username, 'Umucyo Bar')]]);
    }

    /** Step 2: a first code proves the app works; the backup codes are shown this once. */
    public function confirmAuthenticator(Request $request): JsonResponse
    {
        $codes = $this->secondFactor->confirm($this->admin(), $this->code($request));
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => [SecondFactor::WRONG]]);
        }

        return response()->json(['data' => ['backup_codes' => $codes]]);
    }

    public function newBackupCodes(Request $request): JsonResponse
    {
        return response()->json(['data' => ['backup_codes' => $this->secondFactor->regenerate($this->checkBoth($request))]]);
    }

    public function disableAuthenticator(Request $request): JsonResponse
    {
        $this->secondFactor->disable($this->checkBoth($request));

        return response()->json(['message' => 'The authenticator app is turned off.']);
    }

    private function checkBoth(Request $request): PlatformAdmin
    {
        $admin = $this->admin();
        $code = $this->code($request);
        $this->checkPassword($request, $admin);
        if (! $this->secondFactor->verify($admin, $code)) {
            throw ValidationException::withMessages(['code' => [SecondFactor::WRONG]]);
        }

        return $admin;
    }

    private function checkPassword(Request $request, PlatformAdmin $admin): void
    {
        $throttle = new LoginThrottle('platform-password-check:'.$admin->id, 3);
        if ($throttle->tooManyAttempts($request)) {
            throw new TooManyRequestsHttpException($throttle->availableIn($request), 'Too many attempts. Try again later.');
        }
        $current = $request->input('current_password');
        if (! is_string($current) || ! password_verify($current, (string) $admin->password_hash)) {
            $throttle->hit($request);
            throw ValidationException::withMessages(['current_password' => [self::WRONG_PASSWORD]]);
        }
        $throttle->clear($request);
    }

    private function code(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::query()->findOrFail((int) Auth::guard('platform')->id());
    }

    private function record(string $action, PlatformAdmin $admin): void
    {
        $this->audit->record($action, null, 'platform_admin', $admin->id, $admin->username.'; platform_admin_id: '.$admin->id);
    }
}
