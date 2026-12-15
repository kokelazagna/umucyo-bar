<?php

namespace App\Http\Controllers\Auth;

use App\Enums\ActiveStatus;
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
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * D-123: a bar registers itself. One transaction creates the organization, its first owner and a 14-day trial
 * (plan `trial`, D-109), then the owner is signed in. Off unless `landing.registration` is on. The organization
 * is always new: nothing in the request can name an existing one. Retiring the `trial` plan closes registration.
 */
class RegistrationController
{
    public const CLOSED = 'Registration is closed at the moment. Book a demo instead.';

    public function __construct(private readonly CreateOrganization $organizations, private readonly SessionController $session) {}

    /** D-129: nobody can accept a text that is not shown, so sign-up stays closed until both texts are finished. */
    public static function open(): bool
    {
        return config('landing.registration') && LegalText::available('terms') && LegalText::available('privacy');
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
        $owner = ['full_name' => LegacyInput::text($in, 'full_name'), 'username' => $this->username($email), 'email' => $email,
            'phone' => LegacyInput::text($in, 'phone'), 'role_id' => Members::ownerRoleId(), 'status' => 'active'];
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

        $plan = $this->trialPlan();
        try {
            $membership = $this->organizations->create($name, $this->slug($name), $owner, $password, 'self sign-up', function (Organization $organization, User $user) use ($plan, $request) {
                (new OrganizationSubscription)->fill(['plan_id' => $plan->id, 'status' => 'trial',
                    'trial_ends_at' => now()->addDays((int) config('landing.trial_days'))->toDateString(), 'notes' => 'Self sign-up'])
                    ->forceFill(['organization_id' => $organization->id])->save();
                TenantContext::current()->runFor($organization->id, fn () => TermsAcceptance::create(['user_id' => $user->id,
                    'terms_version' => LegalText::version('terms'), 'privacy_version' => LegalText::version('privacy'), 'ip_address' => $request->ip()]));
            });
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['email' => ['This account already exists. Sign in instead.']]);
            }
            throw $e;
        }

        return $this->session->start($request, $membership->user, $membership)->setStatusCode(201);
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
