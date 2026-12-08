<?php

namespace Tests\Feature\Frontend;

use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Money\MoneyFixtures;
use Tests\TestCase;

/**
 * F4c (D-078/D-079): cash sessions (/cash, /cash/sessions/{id}), expenses (/expenses) and customers and
 * debts (/customers, /customers/{id}, /customers/{id}/statement). The pages are frames over the accepted
 * B4/B6 API; these tests check who may open them, that another organization's session or customer is a
 * 404 page, that controls a role may not use are not rendered (the API refuses them as well), the
 * navigation and that the pages carry no inline code.
 */
class F4cMoneyPagesTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function logout(): void
    {
        $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
        $this->nextRequest();
    }

    /** @return array{0: int, 1: int} [cash session, customer] in the signed-in member's organization */
    private function records(): array
    {
        return [$this->openSession('5000'), $this->newCustomer('20000')];
    }

    public function test_money_pages_follow_the_role(): void
    {
        $matrix = [
            //               cash  expenses  customers
            'owner' => [200, 200, 200],
            'manager' => [200, 200, 200],
            'cashier' => [200, 403, 200],
            'stock_manager' => [403, 403, 403],
        ];
        foreach ($matrix as $role => [$cash, $expenses, $customers]) {
            $this->actingMember('manager');
            [$session, $customer] = $this->records();
            $this->colleagueSignIn($role);
            foreach (['/cash', "/cash/sessions/{$session}"] as $path) {
                $this->page($path)->assertStatus($cash);
            }
            $this->page('/expenses')->assertStatus($expenses);
            foreach (['/customers', "/customers/{$customer}", "/customers/{$customer}/statement"] as $path) {
                $this->page($path)->assertStatus($customers);
            }
            $this->logout();
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/cash')->assertRedirect('/login?return=%2Fcash');
        $this->page('/expenses')->assertRedirect('/login?return=%2Fexpenses');
        $this->page('/customers/3')->assertRedirect('/login?return=%2Fcustomers%2F3');
    }

    public function test_a_session_or_customer_of_another_organization_is_not_found(): void
    {
        $this->actingMember('manager');
        [$foreignSession, $foreignCustomer] = $this->records();

        $this->actingMember('manager');
        [$session, $customer] = $this->records();

        $this->page("/cash/sessions/{$session}")->assertOk()->assertSee('data-ub-cash-session="'.$session.'"', false);
        $this->page("/customers/{$customer}")->assertOk()->assertSee('data-ub-customer="'.$customer.'"', false);
        $this->page("/cash/sessions/{$foreignSession}")->assertNotFound()->assertSee('Error 404');
        $this->page("/customers/{$foreignCustomer}")->assertNotFound()->assertSee('Error 404');
        $this->page("/customers/{$foreignCustomer}/statement")->assertNotFound();
        $this->page('/customers/abc')->assertNotFound();

        $statement = $this->page("/customers/{$customer}/statement")->assertOk()->getContent();
        foreach (['data-ub-customer-statement="'.$customer.'"', 'Customer statement', 'Owed today', 'data-statement-lines', 'data-invoice-print'] as $needle) {
            $this->assertStringContainsString($needle, $statement, $needle);
        }
    }

    public function test_controls_follow_the_ability(): void
    {
        $this->actingMember('manager');
        [$session, $customer] = $this->records();
        $manager = $this->page('/cash')->getContent();
        foreach (['id="cash-deposit"', 'id="cash-withdrawal"', 'id="cash-close"', 'data-cash-action="close"', 'data-cash-check'] as $needle) {
            $this->assertStringContainsString($needle, $manager, "manager: {$needle}");
        }
        $customerPage = $this->page("/customers/{$customer}")->getContent();
        foreach (['name="credit_limit"', 'name="status"', 'id="customer-toggle"', 'id="customer-pay"', 'data-cash-note'] as $needle) {
            $this->assertStringContainsString($needle, $customerPage, "manager: {$needle}");
        }
        $this->assertStringContainsString('data-list-select-all', $this->page('/customers')->getContent());

        $this->colleagueSignIn('cashier');
        $cashier = $this->page('/cash')->getContent();
        $this->assertStringContainsString('id="cash-close"', $cashier, 'a cashier closes the till');
        foreach (['id="cash-deposit"', 'id="cash-withdrawal"'] as $needle) {
            $this->assertStringNotContainsString($needle, $cashier, "cashier: {$needle}");
        }
        $this->assertStringNotContainsString('id="cash-deposit"', $this->page("/cash/sessions/{$session}")->getContent());
        $customerPage = $this->page("/customers/{$customer}")->getContent();
        $this->assertStringContainsString('id="customer-pay"', $customerPage, 'a cashier records debt payments');
        foreach (['name="credit_limit"', 'name="status"', 'id="customer-toggle"'] as $needle) {
            $this->assertStringNotContainsString($needle, $customerPage, "cashier: {$needle}");
        }
        $list = $this->page('/customers')->getContent();
        $this->assertStringNotContainsString('data-list-select-all', $list, 'no bulk deactivate for a cashier');
        $this->assertStringNotContainsString('data-row-toggle', $list);
        $this->assertStringNotContainsString('name="credit_limit"', $list);
    }

    public function test_lists_and_dialogs_have_their_markers_and_no_delete(): void
    {
        $this->actingMember('manager');
        $this->records();
        foreach (['/cash' => 'cash-sessions', '/expenses' => 'expenses', '/customers' => 'customers'] as $path => $id) {
            $html = $this->page($path)->assertOk()->getContent();
            $this->assertStringContainsString('id="'.$id.'-per-page"', $html, $path);
            $this->assertStringContainsString('data-list-form', $html, $path);
            $this->assertDoesNotMatchRegularExpression('~data-row-delete|>\s*Delete\s*<~i', $html, $path);
        }
        $expenses = $this->page('/expenses')->getContent();
        foreach (['data-expense-form', 'name="category_other"', 'name="expense_date"', 'data-cash-note', 'data-expenses-total'] as $needle) {
            $this->assertStringContainsString($needle, $expenses, $needle);
        }
        $cash = $this->page('/cash')->getContent();
        $this->assertStringContainsString('id="pos-open-session-form"', $cash, 'the shared open-session dialog');
        $this->assertStringContainsString('name="notes"', $cash, 'the close dialog takes a note for a difference');
    }

    public function test_navigation_links_the_money_pages_and_marks_them_current(): void
    {
        $this->actingMember('manager');
        [$session, $customer] = $this->records();
        $home = $this->page('/')->assertOk()->getContent();
        foreach (['Cash sessions', 'Expenses', 'Customers and debts'] as $label) {
            $this->assertDoesNotMatchRegularExpression('~ub-sidebar__link--soon[^>]*>(?:(?!</a>).)*'.preg_quote($label, '~').'~s', $home, $label);
        }
        foreach (['/cash' => '/cash', "/cash/sessions/{$session}" => '/cash', '/expenses' => '/expenses', '/customers' => '/customers', "/customers/{$customer}" => '/customers'] as $path => $nav) {
            $html = $this->page($path)->assertOk()->getContent();
            preg_match('~<a href="'.preg_quote(url($nav), '~').'"[^>]*>~', $html, $link);
            $this->assertStringContainsString('aria-current="page"', $link[0] ?? '', $path);
        }
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        [$session, $customer] = $this->records();
        foreach (['/cash', "/cash/sessions/{$session}", '/expenses', '/customers', "/customers/{$customer}", "/customers/{$customer}/statement"] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
        }
    }

    /** Signs in a member of the current organization with another role (fixtures: colleague). */
    private function colleagueSignIn(string $role): void
    {
        $organization = $this->currentOrganization();
        $this->logout();
        $this->actingMember($role, Organization::query()->findOrFail($organization));
    }
}
