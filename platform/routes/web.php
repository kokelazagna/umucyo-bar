<?php

use App\Http\Middleware\RenderWebPageErrors;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\TableSession;
use App\Support\View\Shell;
use Illuminate\Http\Request;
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
    Route::view('/forgot-password', 'auth.forgot-password')->name('password.request');
    Route::get('/reset-password', fn (Request $request) => view('auth.reset-password', [
        'token' => (string) $request->query('token', ''),
        'email' => (string) $request->query('email', ''),
    ]))->name('password.reset');
});

// F1: pages of the signed-in member. Same session guard and tenant checks as the API.
Route::middleware(['auth', RenderWebPageErrors::class, 'tenant'])->group(function () {
    Route::view('/', 'dashboard.index')->middleware('can:dashboard.view')->name('home');
    Route::view('/profile', 'account.profile')->name('profile');

    // F2a (D-067/D-068): point of sale and sales. The page checks the ability; the API checks every call again.
    // Module pages are named web.* so they never collide with the unprefixed /api/v1 route names.
    Route::view('/pos', 'pos.index')->middleware('can:pos.sell')->name('web.pos');
    Route::middleware('can:tables.serve')->group(function () {
        Route::view('/tables', 'tables.index')->name('web.tables.index');
        Route::get('/tables/tabs/{tab}', fn (int $tab) => view('tables.tab', ['tab' => TableSession::query()->findOrFail($tab)]))->whereNumber('tab')->name('web.tables.tab');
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
