{{--
    D-115 step C: one invoice (GET platform/invoices/{id}) with its lines and payments. Record a payment
    (POST …/payments), void the invoice (only without recorded payments) or a payment; print. Void, never delete.
--}}
<x-layouts.platform title="Invoice">
    <x-slot:head>@vite('resources/js/pages/platform-billing.js')</x-slot:head>

    <div class="ub-stack" data-platform-invoice data-invoice-id="{{ $invoice }}">
        <x-ui.breadcrumbs :items="['Billing' => route('web.platform.billing'), 'Invoice' => null]" />
        <x-ui.page-header title="Invoice" data-invoice-title>
            <x-slot:actions>
                <x-ui.button icon="printer" href="{{ route('web.platform.billing.print', $invoice) }}" target="_blank" rel="noopener">Print</x-ui.button>
                <x-ui.button variant="danger" icon="ban" data-ub-open="invoice-void" data-invoice-void-open hidden>Void invoice</x-ui.button>
                <x-ui.button variant="primary" icon="banknote" data-ub-open="invoice-pay" data-invoice-pay-open hidden>Record payment</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.error-state title="The invoice could not be loaded" text="Check the connection, then try again." data-invoice-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-invoice-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-platform-grid ub-platform-grid--wide" data-invoice-body aria-busy="true">
            <div class="ub-stack">
                <x-ui.card title="Lines" :flush="true">
                    <x-ui.table caption="Invoice lines" :caption-hidden="true" class="ub-table--dense" body="data-invoice-lines">
                        <x-slot:head><x-ui.th>Description</x-ui.th><x-ui.th :numeric="true">Qty</x-ui.th><x-ui.th :numeric="true">Price</x-ui.th><x-ui.th :numeric="true">Amount</x-ui.th></x-slot:head>
                        <tr><td colspan="4"><x-ui.skeleton :lines="2" label="Loading" /></td></tr>
                    </x-ui.table>
                    <dl class="ub-invoice-totals">
                        <div><dt>Total</dt><dd class="ub-num" data-invoice-total>–</dd></div>
                        <div><dt>Paid</dt><dd class="ub-num" data-invoice-paid>–</dd></div>
                        <div class="ub-invoice-totals__balance"><dt>Balance</dt><dd class="ub-num" data-invoice-balance>–</dd></div>
                    </dl>
                    <p class="ub-muted ub-platform-note" data-invoice-vat></p>
                </x-ui.card>
                <x-ui.card title="Payments" :flush="true">
                    <x-ui.table caption="Payments" :caption-hidden="true" class="ub-table--dense" body="data-invoice-payments">
                        <x-slot:head><x-ui.th>Date</x-ui.th><x-ui.th>Method</x-ui.th><x-ui.th class="ub-hide-narrow">Reference</x-ui.th><x-ui.th :numeric="true">Amount</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th class="ub-table__actions">Actions</x-ui.th></x-slot:head>
                        <tr><td colspan="6"><x-ui.skeleton :lines="2" label="Loading" /></td></tr>
                    </x-ui.table>
                </x-ui.card>
            </div>
            <x-ui.card title="Details">
                <x-ui.key-value :items="[]" data-invoice-details />
            </x-ui.card>
        </div>
    </div>

    <x-ui.modal id="invoice-pay" title="Record a payment" size="sm">
        <form class="ub-stack" data-ub-success="event" data-pay-form novalidate>
            <x-ui.form-alert />
            <p class="ub-muted">Record money you have already received. The app does not collect it.</p>
            <x-ui.input type="number" name="amount" id="pay-amount" label="Amount (RWF)" :required="true" min="1" step="1" />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.input type="date" name="paid_on" id="pay-date" label="Paid on" :required="true" :value="now()->format('Y-m-d')" :max="now()->format('Y-m-d')" />
                <x-ui.select name="method" id="pay-method" label="Method" :required="true" :options="['mobile_money' => 'Mobile Money', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'card' => 'Card']" />
            </div>
            <x-ui.input name="reference" id="pay-reference" label="Reference" maxlength="100" hint="For example the Mobile Money transaction ID or the bank reference." />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Record payment</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="invoice-void" title="Void this invoice?" size="sm">
        <form class="ub-stack" data-ub-success="event" data-void-form novalidate>
            <x-ui.form-alert />
            <p>The invoice stays on record, marked void. It cannot be paid afterwards.</p>
            <x-ui.input name="reason" id="void-reason" label="Reason" :required="true" maxlength="255" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" icon="ban">Void invoice</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="payment-void" title="Void this payment?" size="sm">
        <form class="ub-stack" data-ub-success="event" data-payment-void-form novalidate>
            <x-ui.form-alert />
            <p>The payment stays on record, marked void. If the invoice was paid, it becomes unpaid again; the subscription is not changed, so check it on the organization's page.</p>
            <x-ui.input name="reason" id="payment-void-reason" label="Reason" :required="true" maxlength="255" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" icon="ban">Void payment</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.platform>
