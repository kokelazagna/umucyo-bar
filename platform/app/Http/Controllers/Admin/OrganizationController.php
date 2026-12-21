<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationProfile;
use App\Models\OrganizationSubscription;
use App\Services\AuditLogger;
use App\Support\Admin\LogoImage;
use App\Support\Admin\Members;
use App\Support\Admin\OrganizationExport;
use App\Support\Admin\PlanLimit;
use App\Support\Http\LegacyInput;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The session organization (B11 P-052, P-053, P-057; D-143): show, rename, business details and logo (owner,
 * `organization.manage`) and the per-organization export (owner,
 * `organization.export`). The organization comes only from the session.
 */
class OrganizationController extends Controller
{
    public const NAME = 'Organization name is required (2 to 150 characters).';

    public function __construct(private readonly AuditLogger $audit) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->organization())]);
    }

    public function update(Request $request): JsonResponse
    {
        $name = LegacyInput::text($request->all(), 'name');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => [self::NAME]]);
        }
        $details = $this->details($request);
        $organization = DB::transaction(function () use ($name, $details, $request) {
            $organization = Organization::query()->lockForUpdate()->findOrFail(TenantContext::current()->require());
            $old = $organization->name;
            if ($old !== $name) {
                $organization->update(['name' => $name]);
                $this->audit->record('organization_update', $request->user()->id, 'organization', $organization->id, $old.' -> '.$name);
            }
            $this->saveProfile($request, $organization, $details);

            return $organization;
        });

        return response()->json(['data' => $this->payload($organization->refresh())]);
    }

    /** D-143: the logo arrives as a data: URI, is drawn again as a small PNG and printed on this bar's documents. */
    public function updateLogo(Request $request): JsonResponse
    {
        $logo = LogoImage::fromDataUri((string) $request->input('logo'));
        if ($logo === null) {
            throw ValidationException::withMessages(['logo' => ['Choose a PNG, JPG or WebP picture of at most 2 MB.']]);
        }

        return $this->storeLogo($request, $logo);
    }

    public function removeLogo(Request $request): JsonResponse
    {
        return $this->storeLogo($request, null);
    }

    private function storeLogo(Request $request, ?string $logo): JsonResponse
    {
        $organization = DB::transaction(function () use ($request, $logo) {
            $organization = Organization::query()->lockForUpdate()->findOrFail(TenantContext::current()->require());
            $this->saveProfile($request, $organization, ['logo' => $logo]);

            return $organization;
        });

        return response()->json(['data' => $this->payload($organization)]);
    }

    /** Only the fields that were sent; an empty one is cleared. @return array<string, string|null> */
    private function details(Request $request): array
    {
        return $request->validate([
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'tin' => ['sometimes', 'nullable', 'digits:9'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+()\/ .,-]+$/'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:120'],
            'website' => ['sometimes', 'nullable', 'string', 'max:150', 'regex:/^\S+\.\S+$/'],
            'address' => ['sometimes', 'nullable', 'string', 'max:250'],
            'receipt_note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ], ['tin.digits' => 'A TIN has 9 digits.', 'phone.regex' => 'Use digits, spaces and + only.', 'website.regex' => 'Write the address of the website, for example www.mybar.rw.'],
            ['legal_name' => 'registered name', 'receipt_note' => 'receipt message']);
    }

    /** The caller holds the lock on the organization, so two saves never create two rows. @param array<string, string|null> $values */
    private function saveProfile(Request $request, Organization $organization, array $values): void
    {
        $profile = OrganizationProfile::query()->first() ?? new OrganizationProfile;
        $profile->fill($values);
        $changed = array_keys($profile->getDirty());
        if ($changed === [] || (! $profile->exists && array_filter($values, fn ($v) => $v !== null) === [])) {
            return;
        }
        $profile->save();
        $this->audit->record('organization_profile_update', $request->user()->id, 'organization', $organization->id, 'Changed: '.implode(', ', $changed));
    }

    /** B13 G6 (D-056): the organization's plan and usage, read only (owner). No platform notes. */
    public function subscription(): JsonResponse
    {
        $org = TenantContext::current()->require();
        $sub = OrganizationSubscription::query()->with('plan')->where('organization_id', $org)->first();
        $data = OrganizationSubscription::summary($sub, PlanLimit::activeUsers($org));
        unset($data['notes']);

        return response()->json(['data' => $sub === null ? null : $data]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        $export = OrganizationExport::build(TenantContext::current()->require(), (string) $user->username);
        $this->audit->record('organization_export', $user->id, 'organization', TenantContext::current()->require(),
            'Organization export: '.$export['tables'].' tables, '.$export['rows'].' rows, '.filesize($export['file']).' bytes');

        return response()->download($export['file'], $export['name'], ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail(TenantContext::current()->require());
    }

    private function payload(Organization $organization): array
    {
        $profile = OrganizationProfile::query()->first();

        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'status' => $organization->status->value,
            'created_at' => $organization->created_at?->format('Y-m-d H:i:s'),
            'members' => Members::query()->count(),
            ...array_map(fn (string $field) => $profile?->{$field}, array_combine(OrganizationProfile::FIELDS, OrganizationProfile::FIELDS)),
            'logo' => $profile?->logoUri(),
        ];
    }
}
