<?php

namespace App\Support\Tables;

use App\Enums\SyncStatus;
use App\Models\SyncLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * P-033: idempotency keys for table actions, exactly like the POS checkout
 * (P-027). The key is a sync_log row inserted as the FIRST statement of the
 * action's transaction: the global UNIQUE key uq_sync_client stops a
 * duplicate (also a concurrent one), and a refused action rolls its key back
 * so the till can retry. The legacy one-time form token answered
 * "That form was already submitted…"; a duplicate key answers 409 with it.
 */
final class TabKeys
{
    public const FORMAT = '/^[A-Za-z0-9._-]{8,64}$/';

    public const INVALID = 'Invalid idempotency key (this action cannot be accepted).';

    public const DUPLICATE = 'That form was already submitted. Reload the page and check the latest state.';

    public const KEY_REUSED = 'This key was already used for a different request.';

    /** @param  array<string, mixed>  $request */
    public static function claim(string $clientId, string $action, array $request, int $userId): SyncLog
    {
        return SyncLog::create([
            'client_id' => $clientId,
            'user_id' => $userId,
            'action_type' => $action,
            'payload' => json_encode(['hash' => self::hash($request), 'request' => $request], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => SyncStatus::Accepted,
        ]);
    }

    public static function finish(SyncLog $key, string $message, string $refType, int $refId): void
    {
        $key->update(['message' => mb_substr($message, 0, 500), 'result_ref_type' => $refType, 'result_ref_id' => $refId]);
    }

    public static function isDuplicate(UniqueConstraintViolationException $e): bool
    {
        return str_contains($e->getMessage(), "for key 'uq_sync_client'");
    }

    /**
     * The 409 for a key that already exists. Only a key of the current
     * organization (sync_log is tenant-scoped), for the same action and the
     * same request, reveals its result; anything else reveals nothing.
     *
     * @param  array<string, mixed>  $request
     */
    public static function duplicate(string $clientId, string $action, array $request): HttpResponseException
    {
        $row = SyncLog::query()->where('client_id', $clientId)->first();
        if ($row === null) {
            return new HttpResponseException(response()->json(['message' => self::DUPLICATE], 409));
        }
        $payload = json_decode((string) $row->getRawOriginal('payload'), true);
        if (($payload['hash'] ?? null) !== self::hash($request) || $row->getRawOriginal('action_type') !== $action) {
            return new HttpResponseException(response()->json(['message' => self::KEY_REUSED], 409));
        }

        return new HttpResponseException(response()->json(['message' => self::DUPLICATE,
            'ref_type' => $row->result_ref_type, 'ref_id' => $row->result_ref_id], 409));
    }

    /** @param  array<string, mixed>  $request */
    public static function hash(array $request): string
    {
        return hash('sha256', (string) json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
