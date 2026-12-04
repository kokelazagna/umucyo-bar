<?php

use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductUnitController;
use App\Http\Controllers\Catalog\SupplierController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Platform\PlatformSessionController;
use App\Http\Controllers\Purchasing\PurchaseController;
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

/*
| B4 master data. The role check (`can:<ability>`, B3 Gates on the current
| membership) runs before validation, like legacy require_role(); record
| ownership is checked by the Policies in the controllers. Ids are looked up
| through the tenant-scoped models, so another organization's id is a 404.
*/
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::middleware('can:catalog.manage')->group(function () {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}', [CategoryController::class, 'show'])->whereNumber('category')->name('categories.show');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::post('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->whereNumber('category')->name('categories.toggle');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('products.show');
        Route::put('/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
        Route::post('/products/{product}/toggle', [ProductController::class, 'toggle'])->whereNumber('product')->name('products.toggle');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->name('suppliers.show');
        Route::get('/suppliers/{supplier}/history', [SupplierController::class, 'history'])->whereNumber('supplier')->name('suppliers.history');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->whereNumber('supplier')->name('suppliers.update');
        Route::post('/suppliers/{supplier}/toggle', [SupplierController::class, 'toggle'])->whereNumber('supplier')->name('suppliers.toggle');
    });

    Route::middleware('can:settings.manage')->group(function () {
        Route::put('/product-units/{unit}/conversion', [ProductUnitController::class, 'conversion'])->whereNumber('unit')->name('product-units.conversion');
        Route::get('/product-units/history', [ProductUnitController::class, 'history'])->name('product-units.history');
    });

    Route::middleware('can:customers.manage')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
    });
    Route::post('/customers/{customer}/toggle', [CustomerController::class, 'toggle'])
        ->middleware('can:customers.toggle')->whereNumber('customer')->name('customers.toggle');

    /*
    | B5 inventory & purchasing. Supplier payments (legacy purchase/pay and the
    | "amount paid now" field) arrive with the B6 CashLedger (B5 report §1).
    */
    Route::middleware('can:stock.manage')->group(function () {
        Route::get('/stock/movements', [StockController::class, 'movements'])->name('stock.movements');
        Route::get('/stock/adjustments', [StockController::class, 'adjustments'])->name('stock.adjustments');
        Route::post('/stock/adjustments', [StockController::class, 'adjust'])->name('stock.adjust');
    });
    Route::middleware('can:purchases.manage')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
        Route::post('/purchases/{purchase}/confirm', [PurchaseController::class, 'confirm'])->whereNumber('purchase')->name('purchases.confirm');
        Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->whereNumber('purchase')->name('purchases.cancel');
    });
});

Route::prefix('platform')->name('platform.')->group(function () {
    Route::post('/auth/login', [PlatformSessionController::class, 'login'])->name('login');
    Route::middleware(['auth:platform', 'platform.active'])->group(function () {
        Route::post('/auth/logout', [PlatformSessionController::class, 'logout'])->name('logout');
        Route::get('/me', [PlatformSessionController::class, 'me'])->name('me');
    });
});
