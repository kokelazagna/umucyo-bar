<?php

/*
| D-123: the sample bar shown on the landing page ("Your Bar"), two weeks of evenings written by the app's own
| actions. Runs ONLY against the throwaway database umucyo_f1_browser_test, once, in one transaction.
| Every name, price and figure is invented. Accounts use the local test password of f1-seed.php.
|
|   $env:DB_DATABASE='umucyo_f1_browser_test'; C:\xamp84\php\php.exe tests\Browser\landing-seed.php
|
| The clock of PHP and of this database connection is moved, so past evenings get their real dates.
*/

use App\Actions\Cash\CloseCashSession;
use App\Actions\Cash\OpenCashSession;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Inventory\CreateProduct;
use App\Actions\Purchasing\ConfirmPurchase;
use App\Actions\Purchasing\CreatePurchase;
use App\Actions\Sales\CreateSale;
use App\Actions\Tables\PlaceTableOrder;
use App\Models\BarArea;
use App\Models\BarTable;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\User;
use App\Models\WaiterAssignment;
use App\Support\Admin\CreateOrganization;
use App\Support\Admin\Members;
use App\Support\Catalog\LegacyCodes;
use App\Support\Expenses\ExpenseInput;
use App\Support\Purchasing\PurchaseInput;
use App\Support\Sales\CheckoutInput;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ((string) DB::scalar('SELECT DATABASE()') !== 'umucyo_f1_browser_test') {
    fwrite(STDERR, "Refused: this script only seeds the throwaway browser database.\n");
    exit(1);
}
if (Organization::query()->where('slug', 'your-bar')->exists()) {
    echo "The sample bar exists already.\n";
    exit(0);
}

const PASSWORD = 'Browser-Test-1';
mt_srand(20261215); // the same evenings every time
$real = Carbon::now();
$clock = function (Carbon $at): void {
    Carbon::setTestNow($at);
    DB::statement('SET timestamp = '.$at->getTimestamp());
};
$key = fn (): string => 'landing-'.bin2hex(random_bytes(8));

DB::beginTransaction();
$clock($real->copy()->subDays(15)->setTime(10, 0));
$owner = app(CreateOrganization::class)->create('Your Bar', 'your-bar', ['full_name' => 'Aline Uwase', 'username' => 'lp_owner',
    'email' => 'lp_owner@example.test', 'phone' => '', 'role_id' => Members::ownerRoleId(), 'status' => 'active'], PASSWORD, 'landing sample');
$org = $owner->organization;
$me = $owner->user;
Auth::guard('web')->setUser($me);

TenantContext::current()->runFor($org->id, function () use ($org, $me, $clock, $key, $real) {
    $staff = [];
    foreach (['lp_claudine' => ['Claudine M.', 'waiter'], 'lp_eric' => ['Eric N.', 'waiter'], 'lp_grace' => ['Grace I.', 'cashier']] as $username => [$name, $role]) {
        $roleId = Role::query()->where('name', $role)->value('id');
        $u = new User(['full_name' => $name, 'username' => $username, 'email' => $username.'@example.test', 'role_id' => $roleId, 'status' => 'active']);
        $u->forceFill(['organization_id' => $org->id, 'password_hash' => password_hash(PASSWORD, PASSWORD_BCRYPT)])->save();
        (new Membership(['role_id' => $roleId, 'status' => 'active', 'joined_at' => now()]))->forceFill(['organization_id' => $org->id, 'user_id' => $u->id])->save();
        $staff[$username] = $u;
    }

    // name, category, cost, price, bottles in a crate, minimum, crates bought, popularity
    $list = [
        ['Primus 72cl', 'Beer', 900, 1500, 12, 48, 70, 9], ['Mutzig 65cl', 'Beer', 1050, 1800, 12, 48, 62, 8],
        ['Skol Malt 33cl', 'Beer', 750, 1300, 24, 48, 34, 7], ['Heineken 33cl', 'Beer', 1150, 2000, 24, 48, 22, 5],
        ['Virunga Mist 33cl', 'Beer', 950, 1700, 24, 24, 14, 3], ['Fanta Citron 30cl', 'Soft drinks', 420, 800, 24, 48, 28, 6],
        ['Coca-Cola 30cl', 'Soft drinks', 420, 800, 24, 48, 30, 6], ['Inyange water 50cl', 'Soft drinks', 250, 600, 12, 36, 44, 5],
        ['House red, glass', 'Wine', 1800, 4000, 1, 20, 130, 3], ['House white, glass', 'Wine', 1800, 4000, 1, 20, 96, 2],
        ['Gin and tonic', 'Cocktails', 2100, 5000, 1, 20, 120, 2], ['Mojito', 'Cocktails', 2000, 5000, 1, 20, 110, 2],
        ['Brochette and chips', 'Kitchen', 2200, 4500, 1, 15, 210, 5], ['Grilled tilapia', 'Kitchen', 4500, 9000, 1, 8, 60, 2],
    ];
    $products = [];
    foreach ($list as [$name, $category, $cost, $price, $pack, $min, $packs, $weight]) {
        $c = Category::query()->firstOrCreate(['name' => $category], ['status' => 'active']);
        $base = in_array($category, ['Beer', 'Soft drinks'], true) ? 'bottle' : ($category === 'Kitchen' ? 'plate' : 'glass');
        $p = app(CreateProduct::class)(['name' => $name, 'category_id' => $c->id, 'brand' => null, 'barcode' => null, 'base_unit' => $base,
            'purchase_price' => $cost, 'selling_price' => $price, 'min_stock' => $min, 'expiry_date' => null, 'status' => 'active'],
            $pack > 1 ? [['id' => 0, 'name' => 'crate', 'factor' => $pack, 'price' => (string) ($price * $pack), 'remove' => false]] : [], $me->id);
        $units = ProductUnit::query()->where('product_id', $p->id)->orderByDesc('conversion_factor')->pluck('id');
        $products[] = (object) ['id' => $p->id, 'unit' => $units->last(), 'crate' => $units->first(), 'price' => $price, 'cost' => $cost, 'pack' => $pack, 'packs' => $packs, 'weight' => $weight];
    }

    $tables = [];
    foreach ([['Terrace', 'TR', 6, 4], ['Lounge', 'LG', 5, 6], ['Counter', 'CT', 4, 2]] as $i => [$area, $code, $count, $seats]) {
        $a = BarArea::create(['name' => $area, 'sort_order' => $i + 1, 'active' => true]);
        for ($n = $count; $n >= 1; $n--) { // the floor lists the newest first
            $tables[$code.$n] = BarTable::create(['code' => $code.$n, 'area_id' => $a->id, 'capacity' => $seats, 'status' => 'available', 'active' => true, 'floor_position' => ''])->id;
        }
        if ($i < 2) {
            WaiterAssignment::create(['user_id' => $staff[$i === 0 ? 'lp_claudine' : 'lp_eric']->id, 'area_id' => $a->id, 'assigned_by' => $me->id]);
        }
    }
    $regular = Customer::create(['customer_code' => LegacyCodes::nextCustomerCode(), 'full_name' => 'Jean Claude H.', 'phone' => null, 'credit_limit' => 60000, 'current_debt' => 0, 'status' => 'active']);

    $buy = function (array $wanted, string $supplier) use ($me) {
        $in = app()->make(PurchaseInput::class)->collect(['supplier_id' => '__other__', 'supplier_other' => $supplier, 'purchase_date' => now()->toDateString(),
            'payment_method' => 'bank', 'amount_paid' => '0', 'items' => array_map(fn ($w) => ['product_id' => (string) $w[0]->id, 'unit_id' => (string) $w[0]->crate,
                'quantity' => (string) $w[1], 'unit_cost' => (string) ($w[0]->cost * $w[0]->pack)], $wanted)]);
        if ($in->failed()) {
            throw new RuntimeException(json_encode($in->errors));
        }
        app(ConfirmPurchase::class)(app(CreatePurchase::class)($in, $me->id)->id, $me->id);
    };
    $buy(array_map(fn ($p) => [$p, $p->packs], $products), 'Kigali Drinks Depot'); // opening stock

    $basket = function (int $lines) use ($products): array {
        $bag = [];
        foreach ($products as $i => $p) {
            $bag = [...$bag, ...array_fill(0, $p->weight, $i)];
        }
        $picked = [];
        while (count($picked) < $lines) {
            $picked[$bag[mt_rand(0, count($bag) - 1)]] = mt_rand(1, 4);
        }

        return $picked;
    };
    $sell = function (string $method, ?Customer $credit = null) use ($basket, $products, $staff, $key) {
        $items = [];
        $total = 0;
        foreach ($basket(mt_rand(1, 4)) as $i => $qty) {
            $items[] = ['product_id' => $products[$i]->id, 'unit_id' => $products[$i]->unit, 'quantity' => $qty];
            $total += $products[$i]->price * $qty;
        }
        app(CreateSale::class)(new CheckoutInput($key(), $items, $credit ? [] : [['method' => $method, 'amount' => (string) $total, 'reference' => '']],
            '0', $credit ? $credit->id : 0, null, false), $staff['lp_grace']->id, false);
    };
    $spend = function (string $category, string $what, int $amount) use ($me) {
        $in = app()->make(ExpenseInput::class)->collect(['category_id' => '__other__', 'category_other' => $category, 'description' => $what,
            'amount' => (string) $amount, 'payment_method' => 'cash', 'expense_date' => now()->toDateString()]);
        app(CreateExpense::class)($in, $me->id);
    };

    foreach (range(14, 1) as $ago) {
        $day = $real->copy()->subDays($ago);
        if (in_array($ago, [10, 6, 2], true)) { // the depot delivers in the afternoon
            $clock($day->copy()->setTime(15, 0));
            $buy(array_map(fn ($p) => [$p, (int) ceil($p->packs * 0.5)], array_filter($products, fn ($p, $i) => $ago !== 2 || ! in_array($i, [4, 13], true), ARRAY_FILTER_USE_BOTH)), 'Kigali Drinks Depot');
        }
        $clock($day->copy()->setTime(17, 0));
        $session = app(OpenCashSession::class)('50000', $staff['lp_grace']->id);
        $busy = [1 => 12, 2 => 13, 3 => 15, 4 => 18, 5 => 30, 6 => 34, 7 => 22][$day->dayOfWeekIso];
        for ($n = 0; $n < $busy; $n++) {
            $clock($day->copy()->setTime(17, 10)->addMinutes((int) (385 * $n / $busy)));
            $sell(mt_rand(1, 10) <= 6 ? 'cash' : 'mobile_money', $ago === 4 && $n === 9 ? $regular : null);
        }
        $clock($day->copy()->setTime(23, 40));
        $spend(...[['Transport', 'Moto for ice and charcoal', 4500], ['Kitchen', 'Charcoal and spices', 12000], ['Cleaning', 'Cleaning products', 6000]][$ago % 3]);
        $clock($day->copy()->setTime(23, 50));
        $expected = (float) DB::table('cash_transactions')->where('cash_session_id', $session->id)->selectRaw("SUM(IF(direction='in', amount, -amount)) s")->value('s') + 50000;
        app(CloseCashSession::class)($session->id, (string) ($expected - ($ago === 6 ? 2000 : 0)), $ago === 6 ? 'Change given twice at the counter' : null, $me->id);
    }

    // Tonight: the till is open and the floor is busy.
    $clock($real->copy()->subHours(3));
    app(OpenCashSession::class)('50000', $staff['lp_grace']->id);
    for ($n = 0; $n < 11; $n++) {
        $clock($real->copy()->subMinutes(170 - $n * 13));
        $sell($n % 3 === 1 ? 'mobile_money' : 'cash');
    }
    foreach (['TR1' => 95, 'TR2' => 70, 'TR4' => 52, 'TR6' => 12, 'LG1' => 110, 'LG3' => 41, 'LG4' => 24, 'CT2' => 18] as $code => $ago) {
        $clock($real->copy()->subMinutes($ago));
        $lines = [];
        foreach ($basket(mt_rand(2, 4)) as $i => $qty) {
            $lines[] = ['product_id' => $products[$i]->id, 'unit_id' => $products[$i]->unit, 'quantity' => $qty];
        }
        $waiter = $staff[str_starts_with($code, 'TR') ? 'lp_claudine' : (str_starts_with($code, 'LG') ? 'lp_eric' : 'lp_grace')]->id;
        app(PlaceTableOrder::class)($tables[$code], $lines, $key(), $waiter, $waiter);
    }

    // Shelf-sized stock for the pictures (the opening delivery is generous so no evening runs out).
    foreach ($products as $i => $p) {
        DB::table('products')->where('id', $p->id)->update(['quantity_in_stock' => match ($i) {
            4 => 14, 13 => 5, default => DB::raw('ROUND(quantity_in_stock / IF(quantity_in_stock > 400, 10, 4))')
        }]);
    }

    // The pictures show an evening, whatever the hour this runs. Display only.
    $evening = $real->copy()->setTime(22, 40)->diffInMinutes($real);
    DB::table('table_sessions')->where('organization_id', $org->id)->where('status', 'open')->update(['opened_at' => DB::raw('opened_at - INTERVAL '.(int) $evening.' MINUTE')]);
    DB::table('cash_sessions')->where('organization_id', $org->id)->where('status', 'open')->update(['opened_at' => $real->copy()->setTime(17, 0)]);
});
DB::commit();
echo "Sample bar ready.\n";
