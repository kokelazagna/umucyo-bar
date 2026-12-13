<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The audit viewer (legacy user/audit: audit_model.php search_audit_logs,
 * get_audit_actions), owner only: auth:sanctum + tenant + can:audit.view.
 * Rows of the session organization only (the AuditLog tenant scope; platform
 * rows with organization_id NULL are never shown here). Paged (V1).
 */
class AuditLogController extends Controller
{
    public const PER_PAGE = 50;

    public const MAX_PER_PAGE = 200;

    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->select('audit_logs.*', 'users.full_name', 'users.username')
            ->orderByDesc('audit_logs.id');

        $action = $request->query('action');
        if (is_string($action) && trim($action) !== '') {
            $query->where('audit_logs.action', trim($action));
        }
        $user = (int) $request->query('user', '0');
        if ($user > 0) {
            $query->where('audit_logs.user_id', $user);
        }
        // Free-text search (2026-12-10): what the entry says, its action and record, and who did it.
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q->where('audit_logs.details', 'like', $like)
                ->orWhere('audit_logs.action', 'like', $like)
                ->orWhere('audit_logs.entity_type', 'like', $like)
                ->orWhere('audit_logs.ip_address', 'like', $like)
                ->orWhere('users.full_name', 'like', $like)
                ->orWhere('users.username', 'like', $like));
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            $value = $request->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) { // legacy looks_like_date
                $query->where('audit_logs.created_at', $op, $value.$time);
            }
        }

        $perPage = max(1, min(self::MAX_PER_PAGE, (int) $request->query('per_page', (string) self::PER_PAGE)));
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $a) => [
                'id' => $a->id,
                'created_at' => $a->created_at?->format('Y-m-d H:i:s'),
                'user_id' => $a->user_id,
                'full_name' => $a->getAttribute('full_name'),
                'username' => $a->getAttribute('username'),
                'action' => $a->action,
                'entity_type' => $a->entity_type,
                'entity_id' => $a->entity_id,
                'details' => $a->details,
                'ip_address' => $a->ip_address,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Every action name of the organization's log, for the filter list. */
    public function actions(): JsonResponse
    {
        return response()->json(['data' => AuditLog::query()->distinct()->orderBy('action')->pluck('action')->values()]);
    }
}
