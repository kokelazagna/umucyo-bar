<?php

namespace App\Support\Admin;

use App\Enums\OrganizationStatus;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * An organization with its first owner, in one transaction (organizations, users, organization_user). Used by the
 * super admin (B11 P-056) and by self sign-up (D-123), so both create exactly the same rows.
 */
final class CreateOrganization
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{full_name: string, username: string, email: string, phone: string, role_id: int, status: string}  $owner
     * @return array<string, list<string>> user field => messages
     */
    public function ownerErrors(array $owner, string $password, string $password2): array
    {
        $errors = UserRules::errors($owner, $password, $password2, true, Members::roles());
        if ($owner['email'] !== '' && Members::emailTaken($owner['email'], 0)) {
            $errors['email'][] = 'This email is already used by another user.';
        }
        if (Members::usernameTaken($owner['username'], 0)) {
            $errors['username'][] = 'This username is already taken.';
        }

        return $errors;
    }

    /** @param  Closure(Organization, User): void|null  $also  more rows in the same transaction */
    public function create(string $name, string $slug, array $owner, string $password, string $by, ?Closure $also = null): Membership
    {
        return DB::transaction(function () use ($name, $slug, $owner, $password, $by, $also) {
            $organization = Organization::create(['name' => $name, 'slug' => $slug, 'status' => OrganizationStatus::Active]);
            $user = new User(['full_name' => $owner['full_name'], 'username' => $owner['username'],
                'email' => $owner['email'] !== '' ? $owner['email'] : null, 'phone' => $owner['phone'] !== '' ? $owner['phone'] : null,
                'role_id' => $owner['role_id'], 'status' => 'active']);
            $user->forceFill(['organization_id' => $organization->id, 'password_hash' => password_hash($password, PASSWORD_BCRYPT)])->save();
            $membership = new Membership(['role_id' => $owner['role_id'], 'status' => 'active', 'joined_at' => now()]);
            $membership->forceFill(['organization_id' => $organization->id, 'user_id' => $user->id])->save();
            $also?->__invoke($organization, $user);

            TenantContext::current()->runFor($organization->id, fn () => $this->audit->record('organization_create', null, 'organization',
                $organization->id, $name.' ('.$slug.'), first owner '.$owner['username'].'; '.$by));

            return $membership->setRelation('user', $user)->setRelation('organization', $organization);
        });
    }
}
