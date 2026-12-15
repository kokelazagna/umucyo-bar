<?php

namespace App\Http\Controllers\Platform;

use App\Enums\OrganizationStatus;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Admin\Members;
use App\Support\Admin\UserRules;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Http\LegacyInput;
use App\Support\Tenancy\OrganizationScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SUPER_ADMIN organization operations (B11 P-056, P-017): list, show,
 * suspend, activate, create with the first owner, and the platform audit
 * events. `auth:platform` + `platform.active`; no tenant context except while
 * writing the organization's own audit row. Full database backup and restore
 * are not part of the web API (D-010, P-007).
 */
class OrganizationAdminController
{
    public const NAME = 'Organization name is required (2 to 150 characters).';

    public const SLUG = 'The short name must be 3 to 100 characters: lowercase letters, digits or dashes.';

    public const SLUG_TAKEN = 'This short name is already used by another organization.';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = Organization::query()
            ->withCount(['memberships as members' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('id')
            ->paginate(max(1, min(100, (int) $request->query('per_page', '25'))));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Organization $o) => $this->summary($o))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $organization): JsonResponse
    {
        $record = Organization::query()->withCount(['memberships as members' => fn ($q) => $q->where('status', 'active')])->findOrFail($organization);
        $owners = Membership::query()->where('organization_id', $record->id)->where('role_id', Members::ownerRoleId())
            ->with('user')->orderBy('id')->get()
            ->map(fn (Membership $m) => ['full_name' => $m->user->full_name, 'username' => $m->user->username,
                'status' => $m->status->value === 'active' && $m->user->status->value === 'active' ? 'active' : 'inactive'])->values();

        return response()->json(['data' => [...$this->summary($record), 'owners' => $owners]]);
    }

    public function suspend(int $organization): JsonResponse
    {
        return $this->setStatus($organization, OrganizationStatus::Suspended);
    }

    public function activate(int $organization): JsonResponse
    {
        return $this->setStatus($organization, OrganizationStatus::Active);
    }

    /** Create an organization and its first owner (one transaction: organizations, users, organization_user). */
    public function store(Request $request): JsonResponse
    {
        $in = $request->all();
        $name = LegacyInput::text($in, 'name');
        $slug = LegacyInput::text($in, 'slug');
        $owner = [
            'full_name' => LegacyInput::text($in, 'owner_full_name'),
            'username' => LegacyInput::text($in, 'owner_username'),
            'email' => LegacyInput::text($in, 'owner_email'),
            'phone' => LegacyInput::text($in, 'owner_phone'),
            'role_id' => Members::ownerRoleId(),
            'status' => 'active',
        ];
        $password = is_string($in['owner_password'] ?? null) ? $in['owner_password'] : '';
        $password2 = is_string($in['owner_password_confirmation'] ?? null) ? $in['owner_password_confirmation'] : '';

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['name'][] = self::NAME;
        }
        if (! preg_match('/^[a-z0-9-]{3,100}$/', $slug)) {
            $errors['slug'][] = self::SLUG;
        } elseif (Organization::query()->where('slug', $slug)->exists()) {
            $errors['slug'][] = self::SLUG_TAKEN;
        }
        foreach (UserRules::errors($owner, $password, $password2, true, Members::roles()) as $field => $messages) {
            $errors['owner_'.$field] = $messages;
        }
        if ($owner['email'] !== '' && Members::emailTaken($owner['email'], 0)) {
            $errors['owner_email'][] = 'This email is already used by another user.';
        }
        if (Members::usernameTaken($owner['username'], 0)) {
            $errors['owner_username'][] = 'This username is already taken.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $adminId = (int) Auth::guard('platform')->id();
        try {
            $organization = DB::transaction(function () use ($name, $slug, $owner, $password, $adminId) {
                $organization = Organization::create(['name' => $name, 'slug' => $slug, 'status' => OrganizationStatus::Active]);
                $user = new User(['full_name' => $owner['full_name'], 'username' => $owner['username'],
                    'email' => $owner['email'] !== '' ? $owner['email'] : null, 'phone' => $owner['phone'] !== '' ? $owner['phone'] : null,
                    'role_id' => $owner['role_id'], 'status' => 'active']);
                $user->forceFill(['organization_id' => $organization->id, 'password_hash' => password_hash($password, PASSWORD_BCRYPT)])->save();
                $membership = new Membership(['role_id' => $owner['role_id'], 'status' => 'active', 'joined_at' => now()]);
                $membership->forceFill(['organization_id' => $organization->id, 'user_id' => $user->id])->save();

                TenantContext::current()->runFor($organization->id, fn () => $this->audit->record('organization_create', null, 'organization',
                    $organization->id, $name.' ('.$slug.'), first owner '.$owner['username'].'; platform_admin_id: '.$adminId));

                return $organization;
            });
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['slug' => ['The organization or its owner already exists. Check the short name, username and e-mail.']]);
            }
            throw $e;
        }

        return $this->show($organization->id)->setStatusCode(201);
    }

    /**
     * Actions a platform admin performs on an organization. They are written to that organization's log
     * (organization_id set) with no tenant user (user_id NULL); no tenant action uses these names.
     */
    public const PLATFORM_ORGANIZATION_ACTIONS = ['organization_create', 'organization_suspend', 'organization_activate', 'subscription_update',
        // D-115 step C (billing)
        'invoice_issued', 'invoice_payment', 'invoice_void', 'invoice_payment_void'];

    /**
     * Platform events (organization_id NULL), newest first. D-108 step B: `scope=all` adds the platform
     * admins' actions on organizations (PLATFORM_ORGANIZATION_ACTIONS, user_id NULL), with the
     * organization's name; never a tenant user's event.
     */
    public function audit(Request $request): JsonResponse
    {
        $all = $request->query('scope') === 'all';
        $page = AuditLog::query()->withoutGlobalScope(OrganizationScope::class)
            ->where(fn ($q) => $q->whereNull('organization_id')->when($all, fn ($q) => $q->orWhere(fn ($q) => $q
                ->whereNotNull('organization_id')->whereNull('user_id')->whereIn('action', self::PLATFORM_ORGANIZATION_ACTIONS))))
            ->orderByDesc('id')->paginate(max(1, min(200, (int) $request->query('per_page', '50'))));
        $names = Organization::query()->whereIn('id', $page->getCollection()->pluck('organization_id')->filter()->unique())->pluck('name', 'id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $a) => [
                'id' => $a->id, 'created_at' => $a->created_at?->format('Y-m-d H:i:s'), 'action' => $a->action,
                'details' => $a->details, 'ip_address' => $a->ip_address,
                'organization_id' => $a->organization_id, 'organization_name' => $a->organization_id ? ($names[$a->organization_id] ?? null) : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    private function setStatus(int $organization, OrganizationStatus $status): JsonResponse
    {
        $adminId = (int) Auth::guard('platform')->id();
        DB::transaction(function () use ($organization, $status, $adminId) {
            $record = Organization::query()->lockForUpdate()->findOrFail($organization);
            if ($record->status === $status) {
                throw ValidationException::withMessages(['status' => ['The organization is already '.$status->value.'.']]);
            }
            $record->update(['status' => $status]);
            $action = $status === OrganizationStatus::Suspended ? 'organization_suspend' : 'organization_activate';
            TenantContext::current()->runFor($record->id, fn () => $this->audit->record($action, null, 'organization', $record->id,
                $record->name.'; platform_admin_id: '.$adminId));
        });

        return $this->show($organization);
    }

    private function summary(Organization $o): array
    {
        return [
            'id' => $o->id, 'name' => $o->name, 'slug' => $o->slug, 'status' => $o->status->value,
            'created_at' => $o->created_at?->format('Y-m-d H:i:s'), 'members' => (int) $o->getAttribute('members'),
        ];
    }
}
