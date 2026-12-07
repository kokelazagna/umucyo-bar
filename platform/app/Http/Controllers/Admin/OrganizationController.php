<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Services\AuditLogger;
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
 * The session organization (B11 P-052, P-053, P-057): show, rename (owner,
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
        $organization = DB::transaction(function () use ($name, $request) {
            $organization = Organization::query()->lockForUpdate()->findOrFail(TenantContext::current()->require());
            $old = $organization->name;
            if ($old !== $name) {
                $organization->update(['name' => $name]);
                $this->audit->record('organization_update', $request->user()->id, 'organization', $organization->id, $old.' -> '.$name);
            }

            return $organization;
        });

        return response()->json(['data' => $this->payload($organization->refresh())]);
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
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'status' => $organization->status->value,
            'created_at' => $organization->created_at?->format('Y-m-d H:i:s'),
            'members' => Members::query()->count(),
        ];
    }
}
