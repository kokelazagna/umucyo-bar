<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes `audit_logs` like the legacy audit_log() (audit_service.php:10):
 * the organization comes from the tenant context (NULL = platform event,
 * D-023), the IP from the request, and a logging failure never breaks the
 * workflow (it is reported to the application log instead).
 */
class AuditLogger
{
    public function record(string $action, ?int $userId = null, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $userId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details,
                'ip_address' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Audit log write failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
