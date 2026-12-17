<?php

namespace App\Http\Controllers\Sync;

use App\Actions\Sync\ProcessSyncItem;
use App\Http\Controllers\Controller;
use App\Support\Sync\SyncSnapshot;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The offline sync endpoints (legacy sync_controller.php, P-046), with the
 * legacy JSON contract of public/assets/js/offline.js:
 * - GET  /api/v1/sync/data: {ok, csrf, user {id, name, role}, snapshot, server_time};
 * - POST /api/v1/sync/push: body {_csrf, actions: [...]}; 400 bad_json,
 *   422 no_actions, else {ok: true, results: [...]} (one result per item,
 *   at most 50 items, processed in order).
 * Guests get 401 and a bad CSRF token 419 (the codes offline.js handles, X4);
 * `_csrf` in the body is the CSRF token (LegacyCsrfField, X5).
 * F7: the body may name who made the items (`user_id`, `organization_id`). They are only compared
 * with the session, never used as context: when they differ the answer is 409 other_identity and no
 * item runs or uses up its key (a shared tablet where somebody else signed in meanwhile).
 */
class SyncController extends Controller
{
    public const MAX_ITEMS = 50;

    public function data(Request $request, SyncSnapshot $snapshot): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'ok' => true,
            'csrf' => $request->session()->token(),
            'user' => ['id' => (int) $user->getKey(), 'name' => (string) $user->full_name, 'role' => (string) CurrentMembership::current()->role()],
            'snapshot' => $snapshot->build(),
            'server_time' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function push(Request $request, ProcessSyncItem $process): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (! is_array($body)) {
            return response()->json(['ok' => false, 'error' => 'bad_json'], 400);
        }
        $actions = $body['actions'] ?? null;
        if (! is_array($actions) || $actions === []) {
            return response()->json(['ok' => false, 'error' => 'no_actions'], 422);
        }

        $userId = (int) $request->user()->getKey();
        foreach (['user_id' => $userId, 'organization_id' => TenantContext::current()->require()] as $key => $mine) {
            if (isset($body[$key]) && $body[$key] !== $mine) {
                return response()->json(['ok' => false, 'error' => 'other_identity'], 409);
            }
        }
        $results = [];
        foreach (array_slice($actions, 0, self::MAX_ITEMS, false) as $item) {
            $results[] = $process($item, $userId);
        }

        return response()->json(['ok' => true, 'results' => $results]);
    }
}
