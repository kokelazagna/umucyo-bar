<?php

namespace Tests\Feature\Gaps;

use App\Support\Dashboard\DashboardData;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Reports\ReportsFixtures;
use Tests\TestCase;

/**
 * B13 (D-056): G5 card payments, G9 the online POS catalogue and G4 dashboard
 * periods.
 */
class CardCatalogDashboardTest extends TestCase
{
    use DatabaseTransactions, ReportsFixtures;

    // ---- G5 card -------------------------------------------------------

    public function test_a_card_sale_is_never_drawer_cash_and_is_listed_in_daily_sales(): void
    {
        $this->actingMember('manager');
        $session = $this->openSession('10000');
        [$product, $units] = $this->stockedProduct(48, '800');
        $before = $this->cashRows($session);

        $sale = (int) $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['card', '2400', 'POS-881']]))
            ->assertCreated()->json('data.id');

        $this->assertSame(['card', '2400.00'], array_values((array) DB::table('payments')->where('sale_id', $sale)->first(['method', 'amount'])));
        $this->assertSame($before, $this->cashRows($session), 'card never moves drawer cash');
        $summary = $this->summaryOf($this->report('daily_sales')->assertOk());
        $this->assertSame(['0.00', '0.00', '2400.00'], [$summary['Collected in cash'], $summary['Collected by bank'], $summary['Collected by card']]);
    }

    public function test_a_card_expense_is_accepted_online_without_a_cash_row_and_refused_offline(): void
    {
        $this->actingMember('manager');
        $session = $this->openSession('10000');
        $before = $this->cashRows($session);

        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_id' => '__other__', 'category_other' => 'Repairs '.$this->token(),
            'description' => 'Fridge', 'amount' => '5000', 'payment_method' => 'card', 'expense_date' => now()->format('Y-m-d')])->assertCreated();
        $this->assertSame($before, $this->cashRows($session));

        Cache::flush();
        $result = $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['actions' => [[
            'client_id' => $this->key(), 'type' => 'expense_create', 'created_at' => '2026-12-07T08:00:00.000Z',
            'payload' => ['session_id' => $session, 'payment_method' => 'card', 'amount' => 100, 'description' => 'x'],
        ]]])->assertOk()->json('results.0');
        $this->assertSame(['rejected', 'Card expenses are online only. This expense was rejected.'], [$result['status'], $result['message']]);
    }

    // ---- G9 POS catalogue -----------------------------------------------

    public function test_the_pos_catalogue_lists_sellable_products_with_prices_and_no_costs(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(30, '800');
        $code = (string) DB::table('products')->where('id', $product)->value('product_code');
        $name = (string) DB::table('products')->where('id', $product)->value('name');
        $category = (int) DB::table('products')->where('id', $product)->value('category_id');
        $this->nextRequest()->spa()->postJson("/api/v1/products/{$product}/toggle")->assertOk(); // inactive: hidden
        $this->nextRequest()->spa()->postJson("/api/v1/products/{$product}/toggle")->assertOk(); // active again
        $this->stockProduct(); // a second product in another category

        $this->colleague('cashier', $manager);
        $all = $this->nextRequest()->spa()->getJson('/api/v1/pos/products')->assertOk()->assertJsonPath('meta.total', 2);
        $found = $this->nextRequest()->spa()->getJson('/api/v1/pos/products?q='.urlencode($name))->assertOk()
            ->assertJsonPath('meta.total', 1)->json('data.0');
        $this->assertSame([$product, $code, 30, false], [$found['id'], $found['code'], $found['stock'], $found['low_stock']]);
        $this->assertSame($category, $found['category']['id']);
        $this->assertSame([['bottle', 1, '1200.00', true], ['crate', 24, '27000.00', false]],
            array_map(fn ($u) => [$u['name'], $u['factor'], $u['price'], $u['is_base']], $found['units']));
        $this->assertSame($units['crate'], $found['units'][1]['id']);
        $json = json_encode($all->json());
        foreach (['purchase_price', 'cost', 'average_cost', 'unit_cost'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json);
        }
        $this->nextRequest()->spa()->getJson("/api/v1/pos/products?category={$category}")->assertOk()->assertJsonPath('meta.total', 1);
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products?q='.urlencode('%'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products?per_page=1&page=2')->assertOk()
            ->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.last_page', 2)->assertJsonCount(1, 'data');

        DB::table('products')->where('id', $product)->update(['status' => 'inactive']);
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_the_pos_catalogue_is_for_sellers_and_never_shows_another_organization(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product] = $this->stockedProduct(10, '800');
        $name = (string) DB::table('products')->where('id', $product)->value('name');

        $this->actingMember('manager'); // another organization
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products?q='.urlencode($name))->assertOk()->assertJsonPath('meta.total', 0);
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products')->assertOk()->assertJsonPath('meta.total', 0);

        $this->colleague('stock_manager', $manager);
        $this->nextRequest()->spa()->getJson('/api/v1/pos/products')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->spa()->getJson('/api/v1/pos/products')->assertUnauthorized();
    }

    // ---- G4 dashboard periods -------------------------------------------

    public function test_dashboard_periods_use_the_same_formulas_over_their_dates(): void
    {
        [, $organization] = $this->actingMember('manager');
        $this->openSession('10000');
        [$product, $units] = $this->stockedProduct(48, '800');
        $first = (int) $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['cash', '2400']]))->assertCreated()->json('data.id');
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']]))->assertCreated();

        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'));
        $monthStart = $today->copy()->startOfMonth();
        $earlier = $today->isSameDay($monthStart) ? $today : $today->copy()->subDay();
        // Move the first sale (and its payment) to an earlier day of the month.
        DB::table('sales')->where('id', $first)->update(['sale_date' => $earlier->format('Y-m-d').' 10:00:00']);
        DB::table('payments')->where('sale_id', $first)->update(['paid_at' => $earlier->format('Y-m-d').' 10:00:00']);

        $default = $this->nextRequest()->spa()->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $this->assertSame(['key' => 'today', 'from' => $today->format('Y-m-d'), 'to' => $today->format('Y-m-d')], $default['period']);
        $this->assertSame($default['today'], $default['figures'], 'the default period is exactly today');

        $month = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=this_month')->assertOk()->json('data');
        $this->assertSame(['this_month', $monthStart->format('Y-m-d'), $today->format('Y-m-d')], array_values($month['period']));
        $this->assertSame([2, '3600.00', '1200.00', '3600.00'], [$month['figures']['sales_n'], $month['figures']['sales'], $month['figures']['gross'], $month['figures']['cash']]);
        $this->assertSame($default['today'], $month['today'], '`today` never changes with the period');

        $data = new DashboardData($organization->id);
        $sum = ['sales' => '0', 'sales_n' => 0, 'cash' => '0', 'gross' => '0', 'expenses' => '0', 'purchases' => '0'];
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            $f = $data->figures($d->format('Y-m-d'), $d->format('Y-m-d'));
            foreach (['sales', 'cash', 'gross', 'expenses', 'purchases'] as $k) {
                $sum[$k] = bcadd($sum[$k], $f[$k], 2);
            }
            $sum['sales_n'] += $f['sales_n'];
        }
        foreach ($sum as $k => $v) {
            $this->assertEquals($v, $month['figures'][$k], "{$k}: the month equals the sum of its days");
        }

        $yesterday = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=yesterday')->assertOk()->json('data.period');
        $this->assertSame([$today->copy()->subDay()->format('Y-m-d'), $today->copy()->subDay()->format('Y-m-d')], [$yesterday['from'], $yesterday['to']]);
        $week = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=this_week')->assertOk()->json('data.period');
        $this->assertSame($today->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'), $week['from']);
        $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=last_year')->assertStatus(422)->assertJsonValidationErrors('period');
    }

    // ---- D-085 custom period (one day or a date range) --------------------

    public function test_a_custom_dashboard_period_covers_one_day_or_a_range_with_the_same_formulas(): void
    {
        [, $organization] = $this->actingMember('manager');
        $this->openSession('10000');
        [$product, $units] = $this->stockedProduct(48, '800');
        $first = (int) $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['cash', '2400']]))->assertCreated()->json('data.id');
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']]))->assertCreated();

        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'));
        $earlier = $today->copy()->subDays(3);
        DB::table('sales')->where('id', $first)->update(['sale_date' => $earlier->format('Y-m-d').' 10:00:00']);
        DB::table('payments')->where('sale_id', $first)->update(['paid_at' => $earlier->format('Y-m-d').' 10:00:00']);
        $url = fn (string $from, string $to = '') => '/api/v1/dashboard?period=custom&from='.$from.($to === '' ? '' : '&to='.$to);

        $day = $this->nextRequest()->spa()->getJson($url($earlier->format('Y-m-d'), $earlier->format('Y-m-d')))->assertOk()->json('data');
        $this->assertSame(['key' => 'custom', 'from' => $earlier->format('Y-m-d'), 'to' => $earlier->format('Y-m-d')], $day['period']);
        $this->assertSame([1, '2400.00'], [$day['figures']['sales_n'], $day['figures']['sales']]);

        $range = $this->nextRequest()->spa()->getJson($url($earlier->format('Y-m-d'), $today->format('Y-m-d')))->assertOk()->json('data');
        $this->assertSame([2, '3600.00'], [$range['figures']['sales_n'], $range['figures']['sales']]);
        $this->assertEquals((new DashboardData($organization->id))->figures($earlier->format('Y-m-d'), $today->format('Y-m-d')), $range['figures']);
        $this->assertSame($range['today'], $this->nextRequest()->spa()->getJson('/api/v1/dashboard')->assertOk()->json('data.today'), '`today` never changes with the period');

        $todayOnly = $this->nextRequest()->spa()->getJson($url($today->format('Y-m-d')))->assertOk()->json('data');
        $this->assertSame([$today->format('Y-m-d'), $today->format('Y-m-d')], [$todayOnly['period']['from'], $todayOnly['period']['to']], 'no end date means one day');
        $this->assertSame([1, '1200.00'], [$todayOnly['figures']['sales_n'], $todayOnly['figures']['sales']]);
    }

    public function test_a_custom_dashboard_period_refuses_bad_future_reversed_and_long_ranges(): void
    {
        $this->actingMember('manager');
        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'));
        $cases = [
            ['from=bad', 'Choose a valid start and end date.'],
            ['from=2026-02-30&to=2026-03-01', 'Choose a valid start and end date.'],
            ['from='.$today->copy()->addDay()->format('Y-m-d'), 'The end date cannot be after today.'],
            ['from='.$today->format('Y-m-d').'&to='.$today->copy()->subDay()->format('Y-m-d'), 'The start date must be on or before the end date.'],
            ['from='.$today->copy()->subDays(366)->format('Y-m-d').'&to='.$today->format('Y-m-d'), 'Choose at most one year.'],
        ];
        foreach ($cases as [$query, $message]) {
            $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=custom&'.$query)
                ->assertStatus(422)->assertJsonPath('errors.from.0', $message);
        }
        $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=custom&from='.$today->copy()->subDays(365)->format('Y-m-d').'&to='.$today->format('Y-m-d'))->assertOk();
    }

    public function test_a_custom_dashboard_period_only_counts_the_session_organization(): void
    {
        [$managerB] = $this->actingMember('manager');
        $this->openSession('10000');
        [$product, $units] = $this->stockedProduct(48, '800');
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['cash', '2400']]))->assertCreated();
        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'))->format('Y-m-d');
        $orgB = (int) $managerB->organization_id;

        $this->actingMember('manager');
        $figures = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=custom&from='.$today.'&to='.$today.'&organization_id='.$orgB)->assertOk()->json('data.figures');
        $this->assertSame([0, '0.00', '0.00'], [$figures['sales_n'], $figures['sales'], $figures['cash']]);
    }

    public function test_dashboard_period_figures_follow_the_money_role(): void
    {
        [$manager] = $this->actingMember('manager');
        $this->colleague('cashier', $manager);
        $data = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?period=this_week')->assertOk()->json('data');
        $this->assertNull($data['figures']);
        $this->assertNull($data['today']);
        $this->assertSame('this_week', $data['period']['key']);
    }
}
