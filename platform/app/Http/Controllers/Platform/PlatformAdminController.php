<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformAdminStatus;
use App\Models\PlatformAdmin;
use App\Services\AuditLogger;
use App\Support\Catalog\DatabaseErrors;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * B13 G3 (D-056): SUPER_ADMIN accounts managed by SUPER_ADMIN. The same rules
 * as `umucyo:platform-admin:create` (P-017; the command stays for the first
 * account). Disable and enable, never delete. You cannot disable yourself,
 * and the last active administrator is never disabled (the active rows are
 * locked before the check, as K3; defence in depth, because the acting
 * administrator is itself active). Audited as platform events (no
 * organization).
 */
class PlatformAdminController
{
    public const SELF = 'You cannot disable your own account.';

    public const LAST = 'There must always be at least one active platform administrator.';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => PlatformAdmin::query()->orderBy('id')->get()->map(fn (PlatformAdmin $a) => $this->data($a))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = Validator::make($request->only(['full_name', 'username', 'email', 'password', 'password_confirmation']), [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/', 'unique:platform_admins,username'],
            'email' => ['required', 'email', 'max:120', 'unique:platform_admins,email'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ])->validate();

        $actor = (int) Auth::guard('platform')->id();
        try {
            $admin = DB::transaction(function () use ($data, $actor) {
                $admin = new PlatformAdmin(['full_name' => $data['full_name'], 'username' => $data['username'], 'email' => $data['email']]);
                $admin->forceFill(['password_hash' => password_hash($data['password'], PASSWORD_BCRYPT), 'status' => 'active', 'created_by' => $actor])->save();
                $this->audit->record('platform_admin_created', null, 'platform_admin', $admin->id,
                    $admin->username.'; platform_admin_id: '.$actor);

                return $admin;
            });
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['username' => ['This username or e-mail is already used by another administrator.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->data($admin->refresh())], 201);
    }

    public function disable(int $admin): JsonResponse
    {
        return $this->setStatus($admin, PlatformAdminStatus::Disabled);
    }

    public function enable(int $admin): JsonResponse
    {
        return $this->setStatus($admin, PlatformAdminStatus::Active);
    }

    private function setStatus(int $id, PlatformAdminStatus $status): JsonResponse
    {
        $actor = (int) Auth::guard('platform')->id();
        $record = DB::transaction(function () use ($id, $status, $actor) {
            $active = PlatformAdmin::query()->where('status', 'active')->lockForUpdate()->pluck('id')->map(fn ($v) => (int) $v)->all();
            $record = PlatformAdmin::query()->lockForUpdate()->findOrFail($id);
            if ($record->status === $status) {
                throw ValidationException::withMessages(['status' => ['This administrator is already '.$status->value.'.']]);
            }
            if ($status === PlatformAdminStatus::Disabled) {
                if ($record->id === $actor) {
                    throw ValidationException::withMessages(['id' => [self::SELF]]);
                }
                if (count(array_diff($active, [$record->id])) < 1) {
                    throw ValidationException::withMessages(['id' => [self::LAST]]);
                }
            }
            $record->forceFill(['status' => $status, 'disabled_at' => $status === PlatformAdminStatus::Disabled ? now() : null])->save();
            $this->audit->record($status === PlatformAdminStatus::Disabled ? 'platform_admin_disabled' : 'platform_admin_enabled',
                null, 'platform_admin', $record->id, $record->username.'; platform_admin_id: '.$actor);

            return $record;
        });

        return response()->json(['data' => $this->data($record)]);
    }

    private function data(PlatformAdmin $a): array
    {
        return [
            'id' => (int) $a->id, 'full_name' => $a->full_name, 'username' => $a->username, 'email' => $a->email,
            'status' => $a->status->value, 'last_login_at' => $a->last_login_at?->format('Y-m-d H:i:s'),
            'disabled_at' => $a->disabled_at?->format('Y-m-d H:i:s'), 'created_at' => $a->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
