<?php

namespace Tests\Feature\Gaps;

use App\Exceptions\ImmutableRecordException;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Support\Billing\PlatformBilling;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/**
 * D-115 super admin step C: billing records kept by hand. Platform guard only; invoices from plan prices and
 * the set-up fee (once); no overlapping periods; payments never above the balance; a fully paid invoice
 * renews the subscription; void, never delete; overdue invoices set Past due; events in the audit log.
 */
class PlatformBillingTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private int $admin;

    private function platformLogin(): int
    {
        $admin = $this->platformAdmin();
        Cache::flush();
        $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', ['login' => $admin->username, 'password' => self::PASSWORD])->assertOk();

        return $this->admin = $admin->id;
    }

    private function req(): static
    {
        Cache::flush();

        return $this->nextRequest()->spa();
    }

    private function page(string $path)
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function org(string $name = 'Zz Billing bar'): Organization
    {
        $org = Organization::factory()->create(['name' => $name, 'slug' => 'bill-'.uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['organization_id' => $org->id, 'status' => 'active']);
        Membership::factory()->create(['user_id' => $user->id, 'organization_id' => $org->id, 'status' => 'active']);

        return $org;
    }

    private function plan(?int $monthly = 45000, ?int $yearly = 450000, string $status = 'active'): int
    {
        return DB::table('plans')->insertGetId(['code' => 'bill_'.uniqid(), 'name' => 'Bar', 'max_users' => 5,
            'price_monthly' => $monthly, 'price_yearly' => $yearly, 'status' => $status]);
    }

    private function issue(array $body)
    {
        return $this->req()->postJson('/api/v1/platform/invoices', $body);
    }

    public function test_only_the_platform_guard_reaches_billing(): void
    {
        $paths = [['GET', 'platform/invoices'], ['POST', 'platform/invoices'], ['GET', 'platform/invoices/1'],
            ['POST', 'platform/invoices/1/payments'], ['POST', 'platform/invoices/1/void'], ['POST', 'platform/invoice-payments/1/void']];
        foreach ($paths as [$method, $path]) {
            $this->req()->json($method, '/api/v1/'.$path)->assertUnauthorized();
        }
        $this->actingMember('owner');
        foreach ($paths as [$method, $path]) {
            $this->req()->json($method, '/api/v1/'.$path)->assertUnauthorized();
        }
        foreach (['/platform/billing', '/platform/billing/invoices/1', '/platform/billing/invoices/1/print'] as $page) {
            $this->page($page)->assertRedirect(route('web.platform.login'));
        }
    }

    public function test_plans_store_prices(): void
    {
        $this->platformLogin();
        $plan = $this->req()->postJson('/api/v1/platform/plans', ['code' => 'b_'.substr(uniqid(), -8), 'name' => 'Bar', 'max_users' => 5, 'price_monthly' => 45000, 'price_yearly' => 450000])
            ->assertCreated()->json('data');
        $this->assertSame([45000, 450000], [$plan['price_monthly'], $plan['price_yearly']]);
        $this->req()->putJson("/api/v1/platform/plans/{$plan['id']}", ['name' => 'Bar', 'price_monthly' => 50000, 'price_yearly' => null, 'status' => 'active'])
            ->assertOk()->assertJsonPath('data.price_monthly', 50000)->assertJsonPath('data.price_yearly', null);
        $this->req()->putJson("/api/v1/platform/plans/{$plan['id']}", ['name' => 'Bar', 'price_monthly' => -1, 'status' => 'active'])
            ->assertStatus(422)->assertJsonValidationErrors('price_monthly');
    }

    public function test_an_invoice_is_issued_from_the_plan_price_and_the_setup_fee_once(): void
    {
        $this->platformLogin();
        $org = $this->org();
        $plan = $this->plan();
        $today = CarbonImmutable::today();

        $inv = $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month', 'setup_fee' => true])->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^UB-'.$today->format('Y').'-\d{4}$/', $inv['number']);
        $this->assertSame([95000, 0, 95000, 'issued'], [$inv['total'], $inv['paid'], $inv['balance'], $inv['status']]);
        $this->assertSame([$today->toDateString(), $today->addMonthNoOverflow()->subDay()->toDateString()], [$inv['period_start'], $inv['period_end']]);
        $this->assertSame($today->addDays(14)->toDateString(), $inv['due_date']);
        $this->assertSame(['plan', 'setup'], array_column($inv['lines'], 'kind'));
        $this->assertSame('VAT not applicable.', $inv['vat_note']);

        // Next month: the period starts the day after; the set-up fee is refused the second time.
        $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month', 'setup_fee' => true])
            ->assertStatus(422)->assertJsonValidationErrors('setup_fee');
        $next = $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month'])->assertCreated()->json('data');
        $this->assertSame(CarbonImmutable::parse($inv['period_end'])->addDay()->toDateString(), $next['period_start']);
        $this->assertSame((int) substr($inv['number'], -4) + 1, (int) substr($next['number'], -4));

        // No overlapping period, no duplicate invoice.
        $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'year', 'period_start' => $today->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('period_start');
        // Unpriced, retired or nothing to invoice.
        $this->issue(['organization_id' => $org->id, 'plan_id' => $this->plan(45000, null), 'period' => 'year', 'period_start' => $today->addYears(2)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->issue(['organization_id' => $org->id, 'plan_id' => $this->plan(45000, 450000, 'retired'), 'period' => 'month'])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->issue(['organization_id' => $this->org('Zz Empty')->id])->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month', 'period_start' => $today->addYears(3)->toDateString(), 'due_date' => $today->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('due_date');
    }

    public function test_payments_reach_the_total_and_renew_the_subscription(): void
    {
        $this->platformLogin();
        $org = $this->org();
        $plan = $this->plan();
        $today = CarbonImmutable::today()->toDateString();
        DB::table('organization_subscriptions')->insert(['organization_id' => $org->id, 'plan_id' => $plan, 'status' => 'trial', 'trial_ends_at' => $today]);
        $inv = $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month'])->json('data');
        $pay = fn (array $body) => $this->req()->postJson("/api/v1/platform/invoices/{$inv['id']}/payments", $body);

        $pay(['paid_on' => $today, 'amount' => 50000, 'method' => 'mobile_money'])->assertStatus(422)->assertJsonValidationErrors('amount');
        $pay(['paid_on' => CarbonImmutable::tomorrow()->toDateString(), 'amount' => 1000, 'method' => 'bank'])->assertStatus(422)->assertJsonValidationErrors('paid_on');
        $pay(['paid_on' => $today, 'amount' => 1000, 'method' => 'cheque'])->assertStatus(422)->assertJsonValidationErrors('method');

        $half = $pay(['paid_on' => $today, 'amount' => 20000, 'method' => 'mobile_money', 'reference' => 'MP1'])->assertCreated()->json('data');
        $this->assertSame([20000, 25000, 'issued'], [$half['paid'], $half['balance'], $half['status']]);
        $pay(['paid_on' => $today, 'amount' => 20000, 'method' => 'mobile_money', 'reference' => 'MP1'])->assertStatus(409);
        $this->assertSame('trial', DB::table('organization_subscriptions')->where('organization_id', $org->id)->value('status'));

        $full = $pay(['paid_on' => $today, 'amount' => 25000, 'method' => 'bank', 'reference' => 'BK2'])->assertCreated()->json('data');
        $this->assertSame([45000, 0, 'paid'], [$full['paid'], $full['balance'], $full['status']]);
        $sub = DB::table('organization_subscriptions')->where('organization_id', $org->id)->first();
        $this->assertSame(['active', $inv['period_end'], (int) $plan], [$sub->status, $sub->current_period_ends_at, (int) $sub->plan_id]);
        $pay(['paid_on' => $today, 'amount' => 1, 'method' => 'cash'])->assertStatus(409);
        $this->assertSame(2, DB::table('platform_invoice_payments')->where('invoice_id', $inv['id'])->count());
    }

    public function test_void_rules_and_records_are_never_deleted(): void
    {
        $this->platformLogin();
        $org = $this->org();
        $plan = $this->plan();
        $today = CarbonImmutable::today()->toDateString();
        $inv = $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month'])->json('data');
        $paid = $this->req()->postJson("/api/v1/platform/invoices/{$inv['id']}/payments", ['paid_on' => $today, 'amount' => 45000, 'method' => 'cash'])->json('data');
        $this->assertSame('paid', $paid['status']);

        $this->req()->postJson("/api/v1/platform/invoices/{$inv['id']}/void", ['reason' => 'Wrong plan'])->assertStatus(409);
        $this->req()->postJson("/api/v1/platform/invoice-payments/{$paid['payments'][0]['id']}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $reopened = $this->req()->postJson("/api/v1/platform/invoice-payments/{$paid['payments'][0]['id']}/void", ['reason' => 'Typed twice'])->assertOk()->json('data');
        $this->assertSame(['issued', 0, 45000], [$reopened['status'], $reopened['paid'], $reopened['balance']]);
        $this->assertSame('active', DB::table('organization_subscriptions')->where('organization_id', $org->id)->value('status'), 'Left as it is.');

        $void = $this->req()->postJson("/api/v1/platform/invoices/{$inv['id']}/void", ['reason' => 'Wrong plan'])->assertOk()->json('data');
        $this->assertSame(['void', 0], [$void['status'], $void['balance']]);
        $this->req()->postJson("/api/v1/platform/invoices/{$inv['id']}/payments", ['paid_on' => $today, 'amount' => 1, 'method' => 'cash'])->assertStatus(409);
        // A void invoice frees its period.
        $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month', 'period_start' => $inv['period_start']])->assertCreated();

        $this->expectException(ImmutableRecordException::class);
        PlatformInvoice::query()->findOrFail($inv['id'])->delete();
    }

    public function test_overdue_invoices_set_past_due_and_show_in_lists_and_audit(): void
    {
        $this->platformLogin();
        $org = $this->org('Zz Overdue bar');
        $plan = $this->plan();
        DB::table('organization_subscriptions')->insert(['organization_id' => $org->id, 'plan_id' => $plan, 'status' => 'active']);
        $inv = $this->issue(['organization_id' => $org->id, 'plan_id' => $plan, 'period' => 'month'])->json('data');
        DB::table('platform_invoices')->where('id', $inv['id'])->update(['due_date' => CarbonImmutable::today()->subDay()->toDateString()]);

        $this->assertGreaterThanOrEqual(1, app(PlatformBilling::class)->markOverdue());
        $this->assertSame('past_due', DB::table('organization_subscriptions')->where('organization_id', $org->id)->value('status'));
        $this->assertSame(0, app(PlatformBilling::class)->markOverdue() - app(PlatformBilling::class)->markOverdue(), 'Runs again without change.');

        $list = $this->req()->getJson("/api/v1/platform/invoices?status=overdue&organization_id={$org->id}")->assertOk();
        $this->assertSame([$inv['id']], array_column($list->json('data'), 'id'));
        $this->assertTrue($list->json('data.0.overdue'));
        $this->assertSame([1, 45000, 1, 45000], [$list->json('summary.outstanding.invoices'), $list->json('summary.outstanding.amount'),
            $list->json('summary.overdue.invoices'), $list->json('summary.overdue.amount')]);
        $this->req()->getJson('/api/v1/platform/invoices?status=late')->assertStatus(422);

        $events = collect($this->req()->getJson('/api/v1/platform/audit-logs?scope=all&per_page=200')->json('data'))->where('organization_id', $org->id);
        $this->assertEqualsCanonicalizing(['invoice_issued', 'subscription_update'], $events->pluck('action')->unique()->values()->all());
        $this->assertSame('Zz Overdue bar', $events->first()['organization_name']);
    }

    public function test_the_pages_and_the_printed_invoice(): void
    {
        $this->platformLogin();
        $org = $this->org('Zz Printed bar');
        $inv = $this->issue(['organization_id' => $org->id, 'plan_id' => $this->plan(), 'period' => 'year'])->json('data');

        $this->page('/platform/billing')->assertOk()->assertSee('New invoice')->assertSee('name="organization_id"', false);
        $this->page("/platform/billing/invoices/{$inv['id']}")->assertOk()->assertSee('data-invoice-id="'.$inv['id'].'"', false);
        $this->page('/platform/billing/invoices/999999999')->assertNotFound();
        $print = $this->page("/platform/billing/invoices/{$inv['id']}/print")->assertOk();
        $print->assertSee($inv['number'])->assertSee('Zz Printed bar')->assertSee('450,000 RWF')->assertSee('VAT not applicable.');
        $this->page("/platform/organizations/{$org->id}")->assertOk()->assertSee('data-org-invoices="'.$org->id.'"', false);
    }
}
