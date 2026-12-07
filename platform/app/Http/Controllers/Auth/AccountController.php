<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Theme;
use App\Models\UserPreference;
use App\Services\AuditLogger;
use App\Support\Admin\Members;
use App\Support\Admin\UserRules;
use App\Support\Auth\LoginThrottle;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Http\LegacyInput;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * B13 G2 and G8 (D-056): the signed-in user's own account.
 * - profile: full name, e-mail and phone (the B11 rules and messages; the
 *   e-mail stays globally unique). The username and role are not
 *   self-service (owner, B11);
 * - password: the current password is required (throttled like a login);
 *   the new bcrypt hash ends the user's other sessions (Sanctum
 *   AuthenticateSession), this session continues;
 * - preferences: the theme (system, light or dark) in `user_preferences`.
 * Every change is audited in the session organization.
 */
class AccountController
{
    public const THEMES = ['system', 'light', 'dark']; // Theme::cases()

    public const WRONG_PASSWORD = 'Your current password is not correct.';

    public function __construct(private readonly AuditLogger $audit) {}

    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profileData($request)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $in = $request->all();
        $d = [
            'full_name' => LegacyInput::text($in, 'full_name'),
            'username' => (string) $user->username,
            'email' => LegacyInput::text($in, 'email'),
            'phone' => LegacyInput::text($in, 'phone'),
            'role_id' => 0,
            'status' => 'active',
        ];
        $errors = array_intersect_key(UserRules::errors($d, '', '', false, [0 => '']), array_flip(['full_name', 'email', 'phone']));
        if ($d['email'] !== '' && ! isset($errors['email']) && Members::emailTaken($d['email'], (int) $user->id)) {
            $errors['email'][] = 'This email is already used by another user.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            DB::transaction(function () use ($user, $d) {
                $user->fill(['full_name' => $d['full_name'], 'email' => $d['email'] !== '' ? $d['email'] : null,
                    'phone' => $d['phone'] !== '' ? $d['phone'] : null])->save();
                $this->audit->record('profile_update', $user->id, 'user', $user->id, $user->username);
            });
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['email' => ['This email is already used by another user.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->profileData($request)]);
    }

    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $throttle = new LoginThrottle('password-change:'.$user->id, 5);
        if ($throttle->tooManyAttempts($request)) {
            return response()->json(['message' => 'Too many attempts. Try again later.'], 429)
                ->header('Retry-After', (string) $throttle->availableIn($request));
        }

        $current = is_string($request->input('current_password')) ? $request->input('current_password') : '';
        $password = is_string($request->input('password')) ? $request->input('password') : '';
        $password2 = is_string($request->input('password_confirmation')) ? $request->input('password_confirmation') : '';
        if (! password_verify($current, (string) $user->password_hash)) {
            $throttle->hit($request);
            throw ValidationException::withMessages(['current_password' => [self::WRONG_PASSWORD]]);
        }
        $throttle->clear($request);
        if (strlen($password) < 8 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
            throw ValidationException::withMessages(['password' => [UserRules::PASSWORD]]);
        }
        if ($password !== $password2) {
            throw ValidationException::withMessages(['password' => [UserRules::MISMATCH]]);
        }

        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password_hash' => password_hash($password, PASSWORD_BCRYPT)])->save();
            $this->audit->record('password_change', $user->id, 'user', $user->id, $user->username);
        });
        // This session keeps working: AuthenticateSession stores the new hash after this request.
        $request->session()->regenerate();

        return response()->json(['message' => 'Your password has been changed. Your other sessions have been signed out.']);
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => ['theme' => $this->theme((int) $request->user()->id)]]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $theme = (string) $request->input('theme', '');
        if (! in_array($theme, self::THEMES, true)) {
            throw ValidationException::withMessages(['theme' => ['Choose system, light or dark.']]);
        }
        $userId = (int) $request->user()->id;
        $preference = UserPreference::query()->find($userId) ?? (new UserPreference)->forceFill(['user_id' => $userId]);
        $preference->fill(['theme' => $theme])->forceFill(['updated_at' => now()])->save();

        return response()->json(['data' => ['theme' => $this->theme($userId)]]);
    }

    private function theme(int $userId): string
    {
        return UserPreference::query()->find($userId)?->theme->value ?? Theme::System->value;
    }

    private function profileData(Request $request): array
    {
        $user = $request->user();

        return ['id' => (int) $user->id, 'full_name' => $user->full_name, 'username' => $user->username,
            'email' => $user->email, 'phone' => $user->phone];
    }
}
