<?php

use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Platform\PlatformBillingController;
use App\Http\Middleware\RenderWebPageErrors;
use App\Http\Middleware\ShowLandingPage;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\PlatformInvoice;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\TableSession;
use App\Reports\ReportCatalog;
use App\Support\Admin\Members;
use App\Support\Admin\OrganizationExport;
use App\Support\Landing\LegalText;
use App\Support\Landing\PendingSignUp;
use App\Support\View\Shell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/*
| Web pages (D-020 data pattern): the server renders the shell and the page frame;
| data and every action go through /api/v1 from the browser. No business logic here.
*/

// F1 (D-062/D-063): sign-in and password recovery, for guests only.
Route::middleware('guest')->group(function () {
    Route::get('/login', fn (Request $request) => view('auth.login', [
        'return' => Shell::safeReturn($request->query('return')),
        'reset' => $request->boolean('reset'),
    ]))->name('login');
    Route::get('/register', function (Request $request) { // D-123: self sign-up, off until published
        abort_unless(RegistrationController::open(), 404);

        return view('auth.register', ['typed' => (new PendingSignUp($request->session()))->get() ?? []]);
    })->name('register');
    Route::get('/register/confirm', function (Request $request) { // D-130: the code sent to the e-mail address
        abort_unless(RegistrationController::open(), 404);
        $pending = (new PendingSignUp($request->session()))->get();

        return $pending === null ? redirect()->route('register') : view('auth.register-confirm', ['email' => $pending['email']]);
    })->name('register.confirm');
    Route::view('/forgot-password', 'auth.forgot-password')->name('password.request');
    Route::get('/reset-password', fn (Request $request) => view('auth.reset-password', [
        'token' => (string) $request->query('token', ''),
        'email' => (string) $request->query('email', ''),
    ]))->name('password.reset');
});

// F7: what the service worker shows when a page has no saved copy. No personal data: it is kept on the device.
Route::view('/offline', 'offline')->name('offline');

// Privacy notice and terms of service, for everyone. 404 online while a text still has [open points].
Route::get('/{legal}', function (string $legal) {
    abort_unless(LegalText::available($legal), 404);

    return view('landing.legal', ['text' => LegalText::read($legal)]);
})->whereIn('legal', array_keys(LegalText::TITLES))->name('legal');

// D-123: guests see the landing page at `/`; members get their home, with the same checks as every member page.
Route::middleware([ShowLandingPage::class, 'auth', RenderWebPageErrors::class, 'tenant'])->group(function () {
    // D-102: a waiter has no dashboard; their home is the floor.
    Route::get('/', function () {
        if (Gate::allows('dashboard.view')) {
            return view('dashboard.index');
        }
        abort_unless(Gate::allows('tables.order'), 403);

        return redirect()->route('web.tables.order'); // D-105: a waiter starts on the products
    })->name('home');
});

// F1: pages of the signed-in member. Same session guard and tenant checks as the API.
Route::middleware(['auth', RenderWebPageErrors::class, 'tenant'])->group(function () {
    Route::view('/profile', 'account.profile')->name('profile');

    // F2a (D-067/D-068): point of sale and sales. The page checks the ability; the API checks every call again.
    // Module pages are named web.* so they never collide with the unprefixed /api/v1 route names.
    Route::view('/pos', 'pos.index')->middleware('can:pos.sell')->name('web.pos');
    Route::view('/tables/setup', 'tables.setup')->middleware('can:settings.manage')->name('web.tables.setup'); // D-105
    Route::middleware('can:tables.order')->group(function () { // D-102: manager, cashier, waiter
        Route::view('/tables', 'tables.index')->name('web.tables.index');
        Route::view('/tables/my-orders', 'tables.my-orders')->name('web.tables.my-orders');
        Route::view('/tables/order', 'tables.order')->name('web.tables.order'); // D-105: products first, then the table
        // F7b: the tab page without a tab, kept on the device; offline its script reads the number from the address.
        Route::get('/tables/tabs', fn () => view('tables.tab', ['tab' => new TableSession]))->name('web.tables.tab-shell');
        Route::get('/tables/tabs/{tab}', function (int $tab) {
            $session = TableSession::query()->findOrFail($tab);
            Gate::authorize('view', $session); // D-105: a waiter opens only tabs of their tables

            return view('tables.tab', ['tab' => $session]);
        })->whereNumber('tab')->name('web.tables.tab');
    });
    Route::middleware('can:sales.view')->group(function () {
        Route::view('/sales', 'sales.index')->name('web.sales.index');
        // The sale is looked up through the tenant-scoped model: another organization's id is a 404 page.
        Route::get('/sales/{sale}', fn (int $sale) => view('sales.show', ['sale' => Sale::query()->findOrFail($sale)]))
            ->whereNumber('sale')->name('web.sales.show');
        Route::get('/sales/{sale}/receipt', fn (int $sale) => view('sales.receipt', ['sale' => Sale::query()->findOrFail($sale)]))
            ->whereNumber('sale')->name('web.sales.receipt');
    });

    // F4a (D-078/D-079): products, categories and suppliers (catalog.manage: manager, stock manager).
    Route::middleware('can:catalog.manage')->group(function () {
        Route::view('/products', 'products.index')->name('web.products.index');
        Route::view('/products/new', 'products.form', ['product' => null])->name('web.products.create');
        Route::view('/products/categories', 'products.categories')->name('web.products.categories');
        Route::get('/products/{product}', fn (int $product) => view('products.form', ['product' => Product::query()->findOrFail($product)]))
            ->whereNumber('product')->name('web.products.show');
        Route::view('/suppliers', 'suppliers.index')->name('web.suppliers.index');
        Route::get('/suppliers/{supplier}', fn (int $supplier) => view('suppliers.show', ['supplier' => Supplier::query()->findOrFail($supplier)]))
            ->whereNumber('supplier')->name('web.suppliers.show');
    });

    // F4b (D-078/D-079): inventory (stock.manage) and purchases (purchases.manage): manager, stock manager.
    Route::middleware('can:stock.manage')->group(function () {
        Route::view('/inventory', 'inventory.index')->name('web.inventory.index');
        Route::view('/inventory/movements', 'inventory.movements')->name('web.inventory.movements');
        Route::view('/inventory/adjustments', 'inventory.adjustments')->name('web.inventory.adjustments');
    });
    Route::middleware('can:purchases.manage')->group(function () {
        Route::view('/purchases', 'purchases.index')->name('web.purchases.index');
        Route::view('/purchases/new', 'purchases.form')->name('web.purchases.create');
        Route::get('/purchases/{purchase}', fn (int $purchase) => view('purchases.show', ['purchase' => Purchase::query()->findOrFail($purchase)]))
            ->whereNumber('purchase')->name('web.purchases.show');
        Route::get('/purchases/{purchase}/invoice', fn (int $purchase) => view('purchases.invoice', ['purchase' => Purchase::query()->findOrFail($purchase)]))
            ->whereNumber('purchase')->name('web.purchases.invoice');
    });

    // F4c (D-078/D-079): cash sessions (cash.operate: manager, cashier), expenses (expenses.manage:
    // manager), customers and debts (customers.manage: manager, cashier). Owner always.
    Route::middleware('can:cash.operate')->group(function () {
        Route::view('/cash', 'cash.index')->name('web.cash.index');
        Route::get('/cash/sessions/{session}', fn (int $session) => view('cash.show', ['session' => CashSession::query()->findOrFail($session)]))
            ->whereNumber('session')->name('web.cash.show');
    });
    Route::view('/expenses', 'expenses.index')->middleware('can:expenses.manage')->name('web.expenses.index');
    Route::middleware('can:customers.manage')->group(function () {
        Route::view('/customers', 'customers.index')->name('web.customers.index');
        Route::get('/customers/{customer}', fn (int $customer) => view('customers.show', ['customer' => Customer::query()->findOrFail($customer)]))
            ->whereNumber('customer')->name('web.customers.show');
        Route::get('/customers/{customer}/statement', fn (int $customer) => view('customers.statement', ['customer' => Customer::query()->findOrFail($customer)]))
            ->whereNumber('customer')->name('web.customers.statement');
    });

    // F5 (D-093/D-094): reports over the accepted B9 API. The library lists the catalogue entries the
    // role may open (static metadata, no tenant data); a report page checks the report's own ability, so
    // an unknown slug is a 404 page and a report of the other ability a 403 page. Every figure is then
    // loaded from GET reports/{slug}, which checks the role, slug and ability again (P-038).
    $report = function (string $slug): array {
        abort_unless(ReportCatalog::has($slug), 404);
        $info = ReportCatalog::get($slug);
        Gate::authorize($info['ability']);

        return ['slug' => $slug] + $info;
    };
    Route::get('/reports', function () {
        abort_unless(Gate::any([ReportCatalog::SALES_MONEY, ReportCatalog::STOCK]), 403);
        $groups = [];
        foreach (ReportCatalog::REPORTS as $slug => $info) {
            if (Gate::allows($info['ability'])) {
                $groups[$info['group']][] = ['slug' => $slug] + $info;
            }
        }

        return view('reports.index', ['groups' => $groups]);
    })->name('web.reports.index');
    Route::get('/reports/{slug}', fn (string $slug) => view('reports.show', ['report' => $report($slug)]))
        ->where('slug', '[a-z_]+')->name('web.reports.show');
    Route::get('/reports/{slug}/print', fn (string $slug) => view('reports.print', ['report' => $report($slug)]))
        ->where('slug', '[a-z_]+')->name('web.reports.print');

    // F6 (2026-12-10): administration for the owner. Users (`users.manage`), the audit viewer
    // (`audit.view`), the organization (`organization.manage`) and its export
    // (`organization.export`). These pages are frames over the accepted B11 API: every read
    // and write is authorized again there, and the member page resolves the user through the
    // tenant-scoped model, so another organization's id is a 404 page.
    Route::middleware('can:users.manage')->group(function () {
        Route::view('/admin/users', 'admin.users.index')->name('web.admin.users.index');
        Route::view('/admin/users/new', 'admin.users.form', ['member' => null])->name('web.admin.users.create');
        Route::get('/admin/users/{user}', fn (int $user) => view('admin.users.form', ['member' => Members::find($user)]))
            ->whereNumber('user')->name('web.admin.users.show');
    });
    Route::view('/admin/audit-log', 'admin.audit-log')->middleware('can:audit.view')->name('web.admin.audit');
    Route::view('/admin/organization', 'admin.organization')->middleware('can:organization.manage')->name('web.admin.organization');
    Route::get('/admin/export', fn () => view('admin.export', ['tables' => OrganizationExport::tables()]))
        ->middleware('can:organization.export')->name('web.admin.export');
});

// F6b (2026-12-10; first labelled F7, renamed D-099): the platform console, for SUPER_ADMIN only, on its own guard and sign-in page
// (P-017) — never the tenant session. It lists every organization (B11 P-056 API); the pages are
// frames over /api/v1/platform/*, which authorize the platform guard again on every call.
Route::prefix('platform')->name('web.platform.')->group(function () {
    Route::get('/login', function (Request $request) {
        if (Auth::guard('platform')->check()) {
            return redirect()->route('web.platform.overview');
        }

        return view('platform.login');
    })->name('login');
    // D-120: password recovery; the reset also needs an authenticator or backup code.
    Route::view('/forgot-password', 'platform.forgot-password')->name('password.request');
    Route::get('/reset-password', fn (Request $request) => view('platform.reset-password', [
        'token' => (string) $request->query('token', ''),
        'email' => (string) $request->query('email', ''),
    ]))->name('password.reset');

    Route::middleware(['auth:platform', 'platform.active', RenderWebPageErrors::class])->group(function () {
        Route::view('/organizations', 'platform.organizations.index')->name('organizations');
        Route::get('/organizations/{organization}', fn (int $organization) => view('platform.organizations.show', [
            'organization' => Organization::query()->findOrFail($organization),
        ]))->whereNumber('organization')->name('organizations.show');
        // D-108 step B: overview (the console's home) and reports, platform figures only.
        Route::view('/overview', 'platform.overview')->name('overview');
        Route::view('/reports', 'platform.reports')->name('reports');
        // D-108 step A: console pages over the accepted B11/B13 platform API.
        Route::view('/plans', 'platform.plans')->name('plans');
        Route::view('/admins', 'platform.admins')->name('admins');
        Route::view('/audit', 'platform.audit')->name('audit');
        // D-119: the administrator's own account, and the platform settings.
        Route::view('/profile', 'platform.profile')->name('profile');
        Route::view('/settings', 'platform.settings')->name('settings');
        // D-115 step C: billing records kept by hand.
        Route::view('/billing', 'platform.billing')->name('billing');
        Route::get('/billing/invoices/{invoice}', fn (int $invoice) => view('platform.billing.invoice', [
            'invoice' => PlatformInvoice::query()->findOrFail($invoice)->id,
        ]))->whereNumber('invoice')->name('billing.invoice');
        Route::get('/billing/invoices/{invoice}/print', fn (int $invoice, PlatformBillingController $billing) => view('platform.billing.print', [
            'inv' => $billing->detail(PlatformInvoice::query()->findOrFail($invoice)),
        ]))->whereNumber('invoice')->name('billing.print');
    });
});

// F0: the component gallery and the design reference (P-073) are developer tools.
// They answer only when APP_ENV=local and are 404 everywhere else.
Route::get('/_ui', function () {
    abort_unless(app()->isLocal(), 404);

    return view('dev.ui-gallery');
})->name('dev.ui-gallery');

Route::get('/_ui/reference', function () {
    abort_unless(app()->isLocal(), 404);

    return view('dev.ui-reference');
})->name('dev.ui-reference');
