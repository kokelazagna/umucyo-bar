<?php

use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Platform\PlatformSessionController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Versioned JSON API (D-020). Prefix /api/v1 is set in bootstrap/app.php.
| Tenant endpoints: `auth:sanctum` (session cookie, guard `web`) + `tenant`
| (active user, active membership, active organization, TenantContext).
| Platform endpoints (P-017): `auth:platform` + `platform.active`, never a tenant context.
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

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('/login', [SessionController::class, 'login'])->name('login');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [SessionController::class, 'logout'])->name('logout');
        Route::post('/organization', [SessionController::class, 'switchOrganization'])->name('organization');
        Route::get('/me', [SessionController::class, 'me'])->middleware('tenant')->name('me');
    });
});

Route::prefix('platform')->name('platform.')->group(function () {
    Route::post('/auth/login', [PlatformSessionController::class, 'login'])->name('login');
    Route::middleware(['auth:platform', 'platform.active'])->group(function () {
        Route::post('/auth/logout', [PlatformSessionController::class, 'logout'])->name('logout');
        Route::get('/me', [PlatformSessionController::class, 'me'])->name('me');
    });
});
