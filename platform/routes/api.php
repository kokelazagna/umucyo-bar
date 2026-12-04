<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Versioned JSON API (D-020). Prefix /api/v1 is set in bootstrap/app.php.
| B1 exposes only an unauthenticated health check; every business endpoint
| arrives in B3+ behind Sanctum session auth, tenant context and Policies.
*/

Route::get('/health', function () {
    $ok = true;
    try {
        DB::select('SELECT 1');
    } catch (Throwable) {
        $ok = false;
    }

    // No database name, version or other internals are exposed.
    return response()->json(['status' => $ok ? 'ok' : 'degraded', 'database' => $ok], $ok ? 200 : 503);
});
