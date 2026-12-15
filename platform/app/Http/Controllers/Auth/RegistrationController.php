<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ActiveStatus;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\Plan;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Support\Admin\CreateOrganization;
use App\Support\Admin\Members;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Http\LegacyInput;
use App\Support\Landing\LegalText;
use App\Support\Landing\PendingSignUp;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * D-123: a bar registers itself, in two steps (D-130): the form sends a code to the e-mail address, and the right code
 * creates the organization, its first owner and a 14-day trial (plan `trial`, D-109) in one transaction, then signs the
 * owner in. Off unless `landing.registration` is on. The organization
 * is always new: nothing in the request can name an existing one. Retiring the `trial` plan closes registration.
 */
class RegistrationController
{
    public const CLOSED = 'Registration is closed at the moment. Book a demo instead.';

    public function __construct(private readonly CreateOrganization $organizations, private readonly SessionController $session) {}

    /** D-129: nobody can accept a text that is not shown, so sign-up stays closed until both texts are finished.
     *  D-130: nor without a mail server, because the code would reach nobody. */
    public static function open(): bool
    {
        return config('landing.registration') && LegalText::available('terms') && LegalText::available('privacy')
            && (config('landing.legal_drafts') || ! in_array(config('mail.default'), ['log', 'array'], true));
    }

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(self::open(), 404);
        if (! $request->hasSession()) {
            return response()->json(['message' => 'A first-party session cookie is required.'], 403);
        }
        $in = $request->all();
        $name = LegacyInput::text($in, 'bar_name');
        $email = Str::lower(LegacyInput::text($in, 'email'));
        $owner = $this->owner(LegacyInput::text($in, 'full_name'), $email, LegacyInput::text($in, 'phone'));
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';

        // One password field with a show button; recovery by e-mail covers a typing mistake.
        $errors = $this->organizations->ownerErrors($owner, $password, $password);
        unset($errors['username']);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['bar_name'][] = 'Enter the name of your bar (2 to 150 characters).';
        }
        if ($email === '') {
            $errors['email'][] = 'Enter your e-mail address. You sign in with it.';
        }
        if ($owner['phone'] === '') {
            $errors['phone'][] = 'Enter your phone number.';
        }
        if (! in_array($in['accept_terms'] ?? null, ['1', 1, true], true)) {
            $errors['accept_terms'][] = 'Accept the terms of service to create your bar.';
        }
        // A field people never see; programs that fill every field do.
        if (LegacyInput::text($in, 'website') !== '') {
            $errors['bar_name'][] = 'The registration could not be completed.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->trialPlan();
        (new PendingSignUp($request->session()))->start(['bar_name' => $name, 'full_name' => $owner['full_name'], 'phone' => $owner['phone'], 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT), 'terms_version' => LegalText::version('terms'),
            'privacy_version' => LegalText::version('privacy'), 'ip' => $request->ip()]);

        return response()->json(['message' => 'We sent a 6-digit code to '.$email.'.'], 202);
    }

    public function resend(Request $request): JsonResponse
    {
        abort_unless(self::open() && $request->hasSession(), 404);
        (new PendingSignUp($request->session()))->resend();

        return response()->json(['message' => 'We sent a new code. The one before it no longer works.'], 202);
    }

    public function confirm(Request $request): JsonResponse
    {
        abort_unless(self::open() && $request->hasSession(), 404);
        $signUp = new PendingSignUp($request->session());
        $membership = $signUp->confirm(LegacyInput::text($request->all(), 'code'), fn (array $pending) => $this->create($pending));
        $signUp->forget();

        return $this->session->start($request, $membership->user, $membership)->setStatusCode(201);
    }

    private function create(array $pending): Membership
    {
        $taken = fn () => ValidationException::withMessages(['code' => ['This account already exists. Sign in instead.']]);
        if (Members::emailTaken($pending['email'], 0)) {
            throw $taken();
        }
        $plan = $this->trialPlan();
        try {
            return $this->organizations->create($pending['bar_name'], $this->slug($pending['bar_name']), $this->owner($pending['full_name'], $pending['email'], $pending['phone']),
                $pending['password_hash'], 'self sign-up, e-mail confirmed', function (Organization $organization, User $user) use ($plan, $pending) {
                    (new OrganizationSubscription)->fill(['plan_id' => $plan->id, 'status' => 'trial',
                        'trial_ends_at' => now()->addDays((int) config('landing.trial_days'))->toDateString(), 'notes' => 'Self sign-up'])
                        ->forceFill(['organization_id' => $organization->id])->save();
                    // The versions accepted in the form, even if a text changed before the code was entered.
                    TenantContext::current()->runFor($organization->id, fn () => TermsAcceptance::create(['user_id' => $user->id,
                        'terms_version' => $pending['terms_version'], 'privacy_version' => $pending['privacy_version'], 'ip_address' => $pending['ip']]));
                });
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? $taken() : $e;
        }
    }

    private function owner(string $name, string $email, string $phone): array
    {
        return ['full_name' => $name, 'username' => $this->username($email), 'email' => $email, 'phone' => $phone,
            'role_id' => Members::ownerRoleId(), 'status' => 'active'];
    }

    private function trialPlan(): Plan
    {
        $plan = Plan::query()->firstOrCreate(['code' => 'trial'],
            ['name' => 'Trial', 'max_users' => 5, 'max_locations' => 1, 'price_monthly' => 0, 'price_yearly' => 0, 'status' => 'active']);
        if ($plan->status->value !== ActiveStatus::Active->value) {
            throw new ConflictHttpException(self::CLOSED);
        }

        return $plan;
    }

    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 80, '') ?: 'bar';
        $slug = strlen($base) >= 3 ? $base : $base.'-bar';
        while (Organization::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.random_int(1000, 999999);
        }

        return $slug;
    }

    /** The owner signs in with the e-mail; a username is still needed (users.username) and can be used too. */
    private function username(string $email): string
    {
        $base = Str::limit((string) preg_replace('/[^a-z0-9._-]/', '', Str::before($email, '@')), 40, '');
        $base = strlen($base) >= 3 ? $base : 'owner'.$base;
        $username = $base;
        while (Members::usernameTaken($username, 0)) {
            $username = $base.random_int(100, 99999);
        }

        return $username;
    }
}
