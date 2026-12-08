<?php

namespace Tests\Feature\Frontend;

use Tests\TestCase;

/**
 * F0 acceptance criterion 4: components render the accessible names, roles and
 * relationships they promise (labels, aria-describedby, aria-invalid, roles).
 */
class ComponentRenderTest extends TestCase
{
    public function test_input_links_label_hint_and_error(): void
    {
        $html = (string) $this->blade('<x-ui.input name="email" label="E-mail" hint="We never share it." error="Enter a valid e-mail." :required="true" />');

        $this->assertStringContainsString('<label for="f-email"', $html);
        $this->assertStringContainsString('id="f-email"', $html);
        $this->assertStringContainsString('aria-describedby="f-email-hint f-email-error"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('id="f-email-error"', $html);
        $this->assertStringContainsString(' required', $html);
    }

    public function test_input_without_error_has_no_invalid_state(): void
    {
        $html = (string) $this->blade('<x-ui.input name="q" label="Search" />');

        $this->assertStringNotContainsString('aria-invalid', $html);
        $this->assertStringNotContainsString('aria-describedby', $html);
    }

    public function test_money_input_describes_the_currency(): void
    {
        $html = (string) $this->blade('<x-ui.money-input name="amount" label="Amount" />');

        $this->assertStringContainsString('inputmode="decimal"', $html);
        $this->assertStringContainsString('aria-describedby="f-amount-cur"', $html);
        $this->assertStringContainsString('>RWF</span>', $html);
    }

    public function test_icon_only_button_has_an_accessible_name(): void
    {
        $html = (string) $this->blade('<x-ui.button icon="pencil" label="Edit" />');

        $this->assertStringContainsString('aria-label="Edit"', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html); // the icon itself is decorative
    }

    public function test_loading_button_is_busy_and_disabled(): void
    {
        $html = (string) $this->blade('<x-ui.button variant="primary" :loading="true">Save</x-ui.button>');

        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*\sdisabled/', $html);
    }

    public function test_radio_group_is_a_fieldset_with_a_legend(): void
    {
        $html = (string) $this->blade('<x-ui.radio-group name="pay" legend="Payment method" variant="segmented" value="cash" :options="[\'cash\' => \'Cash\', \'card\' => \'Card\']" />');

        $this->assertStringContainsString('<fieldset', $html);
        $this->assertStringContainsString('<legend class="ub-fieldset__legend">Payment method</legend>', $html);
        $this->assertMatchesRegularExpression('/value="cash"\s+checked/', $html);
    }

    public function test_modal_and_confirm_dialog_are_labelled(): void
    {
        $modal = (string) $this->blade('<x-ui.modal id="m" title="Edit product">Body</x-ui.modal>');
        $this->assertStringContainsString('aria-labelledby="m-title"', $modal);
        $this->assertStringContainsString('aria-label="Close"', $modal);

        $confirm = (string) $this->blade('<x-ui.confirm-dialog id="c" title="Cancel sale?" message="Stock returns." />');
        $this->assertStringContainsString('role="alertdialog"', $confirm);
        $this->assertStringContainsString('aria-describedby="c-desc"', $confirm);
        $this->assertStringContainsString('data-ub-once', $confirm);           // duplicate-submit guard
        $this->assertMatchesRegularExpression('/data-ub-close[^>]*autofocus/', $confirm); // Cancel takes focus
    }

    public function test_confirm_dialog_posts_with_csrf(): void
    {
        $this->startSession();
        $html = (string) $this->blade('<x-ui.confirm-dialog id="c" title="Cancel sale?" message="Stock returns." action="/sales/1/cancel" />');

        $this->assertStringContainsString('method="post" action="/sales/1/cancel"', $html);
        $this->assertStringContainsString('name="_token"', $html);
    }

    public function test_tabs_wire_tabs_to_panels(): void
    {
        $html = (string) $this->blade('<x-ui.tabs id="t" :tabs="[\'a\' => \'A\', \'b\' => \'B\']"><x-ui.tab-panel tabs="t" name="a" :active="true">One</x-ui.tab-panel><x-ui.tab-panel tabs="t" name="b">Two</x-ui.tab-panel></x-ui.tabs>');

        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('id="t-a-tab" aria-controls="t-a-panel"', $html);
        $this->assertMatchesRegularExpression('/id="t-a-tab"[^>]*aria-selected="true" tabindex="0"/', $html);
        $this->assertMatchesRegularExpression('/id="t-b-tab"[^>]*aria-selected="false" tabindex="-1"/', $html);
        $this->assertMatchesRegularExpression('/id="t-b-panel"[^>]*hidden/', $html);
    }

    public function test_dropdown_is_a_menu_button(): void
    {
        $html = (string) $this->blade('<x-ui.dropdown id="d" label="Actions"><x-ui.dropdown-item>Edit</x-ui.dropdown-item><x-ui.dropdown-item :checked="true">Dark</x-ui.dropdown-item></x-ui.dropdown>');

        $this->assertStringContainsString('aria-haspopup="menu" aria-expanded="false" aria-controls="d-menu"', $html);
        $this->assertStringContainsString('role="menu" aria-labelledby="d-btn" hidden', $html);
        $this->assertStringContainsString('role="menuitem"', $html);
        $this->assertMatchesRegularExpression('/role="menuitemradio"\s+aria-checked="true"/', $html);
    }

    public function test_table_has_a_caption_and_a_focusable_scroll_region(): void
    {
        $html = (string) $this->blade('<x-ui.table caption="Products"><x-slot:head><x-ui.th :numeric="true" href="#" direction="desc">Stock</x-ui.th></x-slot:head><tr><td>1</td></tr></x-ui.table>');

        $this->assertStringContainsString('role="region" aria-labelledby="tbl-products-cap" tabindex="0"', $html);
        $this->assertStringContainsString('<caption id="tbl-products-cap"', $html);
        $this->assertStringContainsString('aria-sort="descending"', $html);
    }

    public function test_status_never_relies_on_colour_alone(): void
    {
        $badge = (string) $this->blade('<x-ui.badge variant="danger" :dot="true">Cancelled</x-ui.badge>');
        $this->assertStringContainsString('Cancelled', $badge);

        $tile = (string) $this->blade('<x-ui.table-tile name="T2" status="drafts" :total="9000" :drafts="1" />');
        $this->assertStringContainsString('Rounds to serve', $tile);

        $product = (string) $this->blade('<x-ui.product-tile name="Waragi" :price="2500" :stock="0" />');
        $this->assertStringContainsString('Out of stock', $product);
        $this->assertMatchesRegularExpression('/<button[^>]*disabled/', $product);
    }

    public function test_chart_has_a_text_alternative_and_a_zero_based_scale(): void
    {
        $html = (string) $this->blade('<x-ui.chart-bar caption="Sales by day" :data="[\'Mon\' => 400, \'Tue\' => 900]" format="money" />');

        $this->assertStringContainsString('<caption>Sales by day</caption>', $html);
        $this->assertStringContainsString('<th scope="row">Tue</th><td>900 RWF</td>', $html);
        $this->assertStringContainsString('>1k</span>', $html);   // nice top of scale above the 900 peak
        $this->assertStringContainsString('>0</span>', $html);
    }

    public function test_page_states_and_alerts(): void
    {
        $this->assertStringContainsString('role="alert"', (string) $this->blade('<x-ui.error-state reference="ERR-1" />'));
        $this->assertStringContainsString('Reference: <span class="ub-num">ERR-1</span>', (string) $this->blade('<x-ui.error-state reference="ERR-1" />'));
        $this->assertStringContainsString('role="status"', (string) $this->blade('<x-ui.offline-bar state="offline" :pending="2" />'));
        $this->assertStringContainsString('2 actions waiting', strip_tags((string) $this->blade('<x-ui.offline-bar state="offline" :pending="2" />')));
        $this->assertStringContainsString('role="alert"', (string) $this->blade('<x-ui.alert variant="danger" :live="true">No</x-ui.alert>'));
    }

    public function test_output_is_escaped(): void
    {
        $html = (string) $this->blade('<x-ui.input name="n" label="Name" :value="$v" />', ['v' => '"><script>x</script>']);

        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
