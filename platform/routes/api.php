<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Cash\CashSessionController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductUnitController;
use App\Http\Controllers\Catalog\SupplierController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\CustomerDebtController;
use App\Http\Controllers\Expenses\ExpenseController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Platform\OrganizationAdminController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\PlatformAccountController;
use App\Http\Controllers\Platform\PlatformAdminController;
use App\Http\Controllers\Platform\PlatformBillingController;
use App\Http\Controllers\Platform\PlatformPasswordResetController;
use App\Http\Controllers\Platform\PlatformReportController;
use App\Http\Controllers\Platform\PlatformSessionController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Pos\PosCatalogController;
use App\Http\Controllers\Purchasing\PurchaseController;
use App\Http\Controllers\Reports\DashboardController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sync\SyncController;
use App\Http\Controllers\Tables\FloorController;
use App\Http\Controllers\Tables\MyOrdersController;
use App\Http\Controllers\Tables\TableOrderController;
use App\Http\Controllers\Tables\TableSessionController;
use App\Http\Controllers\Tables\WaiterAssignmentController;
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
    Route::post('/register', RegistrationController::class)->middleware('throttle:register')->name('register'); // D-123
    Route::middleware('throttle:register-code')->group(function () { // D-130
        Route::post('/register/confirm', [RegistrationController::class, 'confirm'])->name('register.confirm');
        Route::post('/register/resend', [RegistrationController::class, 'resend'])->name('register.resend');
    });
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [SessionController::class, 'logout'])->name('logout');
        Route::post('/organization', [SessionController::class, 'switchOrganization'])->name('organization');
        Route::get('/me', [SessionController::class, 'me'])->middleware('tenant')->name('me');
        // B13 G2, G8 (D-056): the signed-in user's own profile, password and theme.
        Route::middleware('tenant')->group(function () {
            Route::get('/profile', [AccountController::class, 'profile'])->name('profile.show');
            Route::put('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
            Route::put('/password', [AccountController::class, 'password'])->name('password.update');
            Route::get('/preferences', [AccountController::class, 'preferences'])->name('preferences.show');
            Route::put('/preferences', [AccountController::class, 'updatePreferences'])->name('preferences.update');
        });
    });
    // B13 G1 (D-056): password recovery by e-mail (guest, throttled).
    Route::middleware('throttle:password-reset')->group(function () {
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->name('password.forgot');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.reset');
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
    | B5 inventory & purchasing. Supplier payments (purchase pay and the
    | "amount paid now" field) run on the B6 CashLedger.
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
        Route::post('/purchases/{purchase}/pay', [PurchaseController::class, 'pay'])->whereNumber('purchase')->name('purchases.pay');
    });

    /*
    | B6 money: the till (CashLedger), expenses and customer debts.
    | Legacy cash_controller.php, expense_controller.php, debt_controller.php
    | and customer_controller.php (statement). Role before validation.
    */
    Route::middleware('can:cash.operate')->group(function () {
        Route::get('/cash/sessions', [CashSessionController::class, 'index'])->name('cash.index');
        Route::get('/cash/sessions/current', [CashSessionController::class, 'current'])->name('cash.current');
        Route::post('/cash/sessions', [CashSessionController::class, 'open'])->name('cash.open');
        Route::get('/cash/sessions/{session}', [CashSessionController::class, 'show'])->whereNumber('session')->name('cash.show');
        Route::post('/cash/sessions/{session}/close', [CashSessionController::class, 'close'])->whereNumber('session')->name('cash.close');
    });
    Route::middleware('can:cash.deposit_withdraw')->group(function () {
        Route::post('/cash/sessions/{session}/deposits', [CashSessionController::class, 'deposit'])->whereNumber('session')->name('cash.deposit');
        Route::post('/cash/sessions/{session}/withdrawals', [CashSessionController::class, 'withdraw'])->whereNumber('session')->name('cash.withdraw');
    });
    Route::middleware('can:expenses.manage')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('/expense-categories', [ExpenseController::class, 'categories'])->name('expenses.categories');
    });
    Route::post('/customers/{customer}/payments', [CustomerDebtController::class, 'pay'])
        ->middleware('can:debts.pay')->whereNumber('customer')->name('customers.pay');
    Route::middleware('can:customers.manage')->group(function () {
        Route::get('/customers/{customer}/debts', [CustomerDebtController::class, 'debts'])->whereNumber('customer')->name('customers.debts');
        Route::get('/customers/{customer}/payments', [CustomerDebtController::class, 'payments'])->whereNumber('customer')->name('customers.payments');
        Route::get('/customers/{customer}/statement', [CustomerDebtController::class, 'statement'])->whereNumber('customer')->name('customers.statement');
    });

    /*
    | B7 sales: POS checkout (idempotent, P-027), history, receipt, cancel.
    | Legacy pos_controller.php and sale_controller.php. Role before validation.
    */
    Route::post('/sales', [SaleController::class, 'store'])->middleware('can:pos.sell')->name('sales.store');
    Route::middleware('can:sales.view')->group(function () {
        Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('/sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
    });
    Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel'])
        ->middleware('can:sales.cancel')->whereNumber('sale')->name('sales.cancel');

    /*
    | B8 tables (P-032): the floor (areas, tables), table tabs, draft rounds,
    | serve, settle (idempotent, P-033), close; manager void, transfer, merge.
    | Legacy table_controller.php and settings_controller.php. Role before validation.
    */
    Route::get('/areas', [FloorController::class, 'areas'])->name('areas.index');
    Route::get('/tables', [FloorController::class, 'tables'])->name('tables.index');
    // D-102: My orders (read only): the member's table orders, status and money; managers may pick a member.
    Route::get('/tables/my-orders', MyOrdersController::class)->middleware('can:tables.order')->name('tables.my-orders');
    // D-105: product-first order: open the tab if needed, add the round and serve it, in one transaction (client_id).
    Route::post('/tables/orders', TableOrderController::class)->middleware('can:tables.order')->name('tables.orders');
    Route::middleware('can:settings.manage')->group(function () {
        Route::post('/areas', [FloorController::class, 'storeArea'])->name('areas.store');
        Route::put('/areas/{area}', [FloorController::class, 'updateArea'])->whereNumber('area')->name('areas.update');
        Route::post('/tables', [FloorController::class, 'storeTable'])->name('tables.store');
        Route::put('/tables/{table}', [FloorController::class, 'updateTable'])->whereNumber('table')->name('tables.update');
        // D-105: waiters on areas or single tables (the Floor setup page).
        Route::get('/waiter-assignments', [WaiterAssignmentController::class, 'index'])->name('waiter-assignments.index');
        Route::post('/waiter-assignments', [WaiterAssignmentController::class, 'store'])->name('waiter-assignments.store');
        Route::delete('/waiter-assignments/{assignment}', [WaiterAssignmentController::class, 'destroy'])->whereNumber('assignment')->name('waiter-assignments.destroy');
    });
    // D-102: `tables.order` (manager, cashier, waiter) for the floor, drafts and serve; the controller
    // checks `tables.serve` (manager, cashier) again for settle and close through the policy.
    Route::middleware('can:tables.order')->prefix('table-sessions')->name('table-sessions.')->group(function () {
        Route::get('/', [TableSessionController::class, 'index'])->name('index');
        Route::post('/', [TableSessionController::class, 'open'])->name('open');
        Route::get('/{session}', [TableSessionController::class, 'show'])->whereNumber('session')->name('show');
        Route::post('/{session}/items', [TableSessionController::class, 'addItem'])->whereNumber('session')->name('items.add');
        Route::put('/{session}/items/{item}', [TableSessionController::class, 'updateItem'])->whereNumber(['session', 'item'])->name('items.update');
        Route::delete('/{session}/items/{item}', [TableSessionController::class, 'removeItem'])->whereNumber(['session', 'item'])->name('items.remove');
        Route::delete('/{session}/items', [TableSessionController::class, 'clearDraft'])->whereNumber('session')->name('items.clear');
        Route::post('/{session}/serve', [TableSessionController::class, 'serve'])->whereNumber('session')->name('serve');
        Route::post('/{session}/settle', [TableSessionController::class, 'settle'])->whereNumber('session')->name('settle');
        Route::post('/{session}/close', [TableSessionController::class, 'close'])->whereNumber('session')->name('close');
    });
    Route::middleware('can:tables.manage')->prefix('table-sessions')->name('table-sessions.')->group(function () {
        Route::post('/{session}/void', [TableSessionController::class, 'void'])->whereNumber('session')->name('void');
        Route::post('/{session}/transfer', [TableSessionController::class, 'transfer'])->whereNumber('session')->name('transfer');
        Route::post('/{session}/merge', [TableSessionController::class, 'merge'])->whereNumber('session')->name('merge');
        Route::put('/{session}/waiter', [TableSessionController::class, 'assignWaiter'])->whereNumber('session')->name('waiter'); // D-105
    });

    /*
    | B9 reports and dashboard (P-037, P-038). The report abilities are checked in
    | ReportController in the approved order (role, slug, report role, format)
    | before any report query; the export audit row is written before the build.
    */
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{slug}', [ReportController::class, 'show'])->where('slug', '[a-z_]+')->name('reports.show');
    Route::get('/reports/{slug}/export', [ReportController::class, 'export'])->where('slug', '[a-z_]+')->name('reports.export');
    // B10 offline sync (P-046): the legacy contract; roles per snapshot block and per item (P-048, P-049).
    // B12 P-061 (S9): the offline client sends one item per request, so sync has its own limit.
    Route::middleware('throttle:sync')->withoutMiddleware('throttle:api')->group(function () {
        Route::get('/sync/data', [SyncController::class, 'data'])->name('sync.data');
        Route::post('/sync/push', [SyncController::class, 'push'])->name('sync.push');
    });
    Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
    // B13 G9 (D-056): the online POS catalogue (searchable, paginated, no costs).
    Route::get('/pos/products', [PosCatalogController::class, 'index'])->middleware('can:tables.catalogue')->name('pos.products');

    // B11 administration (P-052, P-053): owner only, as legacy user/* and backup/*.
    Route::middleware('can:users.manage')->group(function () {
        Route::get('/roles', [UserController::class, 'roles'])->name('roles.index');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::put('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::post('/users/{user}/toggle', [UserController::class, 'toggle'])->whereNumber('user')->name('users.toggle');
    });
    Route::middleware('can:audit.view')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/actions', [AuditLogController::class, 'actions'])->name('audit-logs.actions');
    });
    Route::middleware('can:organization.manage')->group(function () {
        Route::get('/organization', [OrganizationController::class, 'show'])->name('organization.show');
        Route::put('/organization', [OrganizationController::class, 'update'])->name('organization.update');
        Route::put('/organization/logo', [OrganizationController::class, 'updateLogo'])->name('organization.logo.update'); // D-143
        Route::delete('/organization/logo', [OrganizationController::class, 'removeLogo'])->name('organization.logo.destroy');
        Route::get('/organization/subscription', [OrganizationController::class, 'subscription'])->name('organization.subscription');
    });
    Route::get('/organization/export', [OrganizationController::class, 'export'])->middleware('can:organization.export')->name('organization.export');
});

Route::prefix('platform')->name('platform.')->group(function () {
    Route::post('/auth/login', [PlatformSessionController::class, 'login'])->name('login');
    // D-120: the second step of the sign-in, and password recovery (e-mailed link plus a code).
    Route::middleware('throttle:password-reset')->group(function () {
        Route::post('/auth/challenge', [PlatformSessionController::class, 'challenge'])->name('challenge');
        Route::post('/auth/forgot-password', [PlatformPasswordResetController::class, 'forgot'])->name('password.forgot');
        Route::post('/auth/reset-password', [PlatformPasswordResetController::class, 'reset'])->name('password.reset');
    });
    Route::middleware(['auth:platform', 'platform.active'])->group(function () {
        Route::post('/auth/logout', [PlatformSessionController::class, 'logout'])->name('logout');
        Route::get('/me', [PlatformSessionController::class, 'me'])->name('me');
        // D-119: own name, e-mail and password.
        Route::put('/me', [PlatformAccountController::class, 'update'])->middleware('throttle:platform')->name('me.update');
        Route::put('/me/password', [PlatformAccountController::class, 'password'])->middleware('throttle:platform')->name('me.password');
        // D-120: the authenticator app, its backup codes, and the platform settings.
        Route::middleware('throttle:platform')->group(function () {
            Route::post('/me/authenticator', [PlatformAccountController::class, 'beginAuthenticator'])->name('me.authenticator');
            Route::post('/me/authenticator/confirm', [PlatformAccountController::class, 'confirmAuthenticator'])->name('me.authenticator.confirm');
            Route::post('/me/authenticator/backup-codes', [PlatformAccountController::class, 'newBackupCodes'])->name('me.authenticator.backup-codes');
            Route::post('/me/authenticator/disable', [PlatformAccountController::class, 'disableAuthenticator'])->name('me.authenticator.disable');
            Route::get('/settings', [PlatformSettingsController::class, 'show'])->name('settings.show');
            Route::put('/settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
        });

        // B11 (P-056): organization operations. No backup or restore in the web API (D-010).
        Route::middleware('throttle:platform')->group(function () {
            Route::get('/organizations', [OrganizationAdminController::class, 'index'])->name('organizations.index');
            Route::post('/organizations', [OrganizationAdminController::class, 'store'])->name('organizations.store');
            Route::get('/organizations/{organization}', [OrganizationAdminController::class, 'show'])->whereNumber('organization')->name('organizations.show');
            Route::post('/organizations/{organization}/suspend', [OrganizationAdminController::class, 'suspend'])->whereNumber('organization')->name('organizations.suspend');
            Route::post('/organizations/{organization}/activate', [OrganizationAdminController::class, 'activate'])->whereNumber('organization')->name('organizations.activate');
            Route::get('/audit-logs', [OrganizationAdminController::class, 'audit'])->name('audit-logs.index');
            // D-108 step B: platform figures only (Q3), read-only.
            Route::get('/overview', [PlatformReportController::class, 'overview'])->name('overview');
            Route::get('/reports/organizations', [PlatformReportController::class, 'organizations'])->name('reports.organizations');

            // B13 G3, G6 (D-056): platform administrators; plan records and subscriptions (no billing).
            Route::get('/admins', [PlatformAdminController::class, 'index'])->name('admins.index');
            Route::post('/admins', [PlatformAdminController::class, 'store'])->name('admins.store');
            Route::post('/admins/{admin}/disable', [PlatformAdminController::class, 'disable'])->whereNumber('admin')->name('admins.disable');
            Route::post('/admins/{admin}/enable', [PlatformAdminController::class, 'enable'])->whereNumber('admin')->name('admins.enable');
            Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
            Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
            Route::put('/plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan')->name('plans.update');
            Route::get('/organizations/{organization}/subscription', [PlanController::class, 'subscription'])->whereNumber('organization')->name('organizations.subscription');
            Route::put('/organizations/{organization}/subscription', [PlanController::class, 'setSubscription'])->whereNumber('organization')->name('organizations.subscription.update');

            // D-115 step C: billing records kept by hand (invoices, payments); void, never delete.
            Route::get('/invoices', [PlatformBillingController::class, 'index'])->name('invoices.index');
            Route::post('/invoices', [PlatformBillingController::class, 'store'])->name('invoices.store');
            Route::get('/invoices/{invoice}', [PlatformBillingController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
            Route::post('/invoices/{invoice}/payments', [PlatformBillingController::class, 'pay'])->whereNumber('invoice')->name('invoices.payments.store');
            Route::post('/invoices/{invoice}/void', [PlatformBillingController::class, 'void'])->whereNumber('invoice')->name('invoices.void');
            Route::post('/invoice-payments/{payment}/void', [PlatformBillingController::class, 'voidPayment'])->whereNumber('payment')->name('invoice-payments.void');
        });
    });
});
