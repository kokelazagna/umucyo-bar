{{--
    F4c customer page (legacy customers/form + customers/statement). Details from GET customers/{id}, saved
    with PUT customers/{id} (credit limit and status: customers.credit, manager). Debts (one per credit
    sale) from GET customers/{id}/debts and payments from GET customers/{id}/payments. Record payment
    (debts.pay: manager, cashier) POST customers/{id}/payments {amount ≤ owed, payment_method, reference,
    notes}: the server spreads it over the oldest debts first; cash goes into the open cash session. No
    client_id (F4-1): locked while saving, a lost answer reloads the customer. The statement prints.
--}}
<x-layouts.app :title="$customer->full_name">
    <x-slot:head>@vite('resources/js/pages/customers.js')</x-slot:head>

    <div class="ub-stack" data-ub-customer="{{ $customer->id }}" data-can-cash="{{ Gate::allows('cash.operate') ? '1' : '0' }}">
        <x-ui.breadcrumbs :items="['Customers and debts' => route('web.customers.index'), $customer->full_name => null]" />
        <x-ui.page-header :title="$customer->full_name" description="What this customer owes, their credit limit and their payments.">
            <x-slot:actions>
                <span class="ub-badge ub-badge--neutral" data-customer-status></span>
                <x-ui.button icon="printer" href="{{ route('web.customers.statement', $customer->id) }}">Statement</x-ui.button>
                @can('customers.toggle')
                    <x-ui.button icon="ban" data-ub-open="customer-toggle" data-customer-toggle-open>Deactivate</x-ui.button>
                @endcan
                @can('debts.pay')
                    <x-ui.button variant="primary" icon="banknote" data-ub-open="customer-pay" data-customer-pay-open hidden>Record payment</x-ui.button>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.error-state title="The customer could not be loaded" text="Check the connection, then try again." data-customer-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-customer-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-stack" data-customer-body>
            <div class="ub-customer-figures" aria-label="Credit">
                <div class="ub-card ub-stat">
                    <p class="ub-stat__label">Owes now</p>
                    <p class="ub-stat__value ub-num" data-customer-sum="owed"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                </div>
                <div class="ub-card ub-stat">
                    <p class="ub-stat__label">Credit limit</p>
                    <p class="ub-stat__value ub-num" data-customer-sum="limit"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                </div>
                <div class="ub-card ub-stat">
                    <p class="ub-stat__label">Credit still available</p>
                    <p class="ub-stat__value ub-num" data-customer-sum="available"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                    <p class="ub-stat__note ub-muted" data-customer-sum="available_note"></p>
                </div>
            </div>

            <div class="ub-detail">
                <div class="ub-detail__main ub-stack">
                    <div class="ub-stack" data-customer-debts>
                        <x-ui.card title="Debts" description="One per sale put on credit. Payments clear the oldest debts first." :flush="true">
                            <x-ui.table caption="Debts of this customer" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                                <x-slot:head>
                                    <x-ui.th>Sale</x-ui.th>
                                    <x-ui.th :numeric="true" class="ub-hide-medium">On credit</x-ui.th>
                                    <x-ui.th :numeric="true" class="ub-hide-medium">Paid</x-ui.th>
                                    <x-ui.th :numeric="true">Still owed</x-ui.th>
                                    <x-ui.th>Status</x-ui.th>
                                </x-slot:head>
                            </x-ui.table>
                            @include('partials.list-states', ['empty' => ['No debts', 'This customer has never bought on credit.'], 'error' => 'Debts'])
                            @include('partials.list-pager', ['label' => 'Debts pages'])
                        </x-ui.card>
                    </div>
                    <div class="ub-stack" data-customer-payments>
                        <x-ui.card title="Payments" description="Money received from this customer against their debts." :flush="true">
                            <x-ui.table caption="Payments of this customer" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                                <x-slot:head>
                                    <x-ui.th>Date</x-ui.th>
                                    <x-ui.th>Method</x-ui.th>
                                    <x-ui.th class="ub-hide-medium">Reference</x-ui.th>
                                    <x-ui.th class="ub-hide-medium">Received by</x-ui.th>
                                    <x-ui.th :numeric="true">Amount</x-ui.th>
                                </x-slot:head>
                            </x-ui.table>
                            @include('partials.list-states', ['empty' => ['No payments yet', 'Payments recorded here clear the debts above.'], 'error' => 'Payments'])
                            @include('partials.list-pager', ['label' => 'Payments pages'])
                        </x-ui.card>
                    </div>
                </div>
                <div class="ub-detail__side ub-stack">
                    <x-ui.card title="Details">
                        <form class="ub-stack" data-ub-api="PUT customers/{{ $customer->id }}" data-ub-success="event" data-customer-form novalidate aria-busy="true">
                            <x-ui.form-alert />
                            @include('customers.partials.fields', ['prefix' => 'edit', 'status' => true])
                            <p class="ub-muted" data-customer-code></p>
                            <div class="ub-form-actions">
                                <x-ui.button type="submit" variant="primary" icon="check">Save changes</x-ui.button>
                            </div>
                        </form>
                    </x-ui.card>
                </div>
            </div>
        </div>
    </div>

    <template id="customer-debt-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link ub-num" data-field="receipt"></a><span class="ub-muted ub-cell-sub" data-field="date"></span></td>
            <td class="ub-num ub-hide-medium" data-field="original"></td>
            <td class="ub-num ub-hide-medium" data-field="paid"></td>
            <td class="ub-num" data-field="balance"></td>
            <td data-slot="status"></td>
        </tr>
    </template>
    <template id="customer-payment-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="date"></td>
            <td data-field="method"></td>
            <td class="ub-hide-medium" data-field="reference"></td>
            <td class="ub-hide-medium" data-field="by"></td>
            <td class="ub-num ub-nowrap" data-field="amount"></td>
        </tr>
    </template>

    @can('debts.pay')
        <x-ui.modal id="customer-pay" title="Record payment" size="sm">
            <form class="ub-stack" data-customer-pay-form novalidate>
                <x-ui.form-alert />
                <p class="ub-muted" data-customer-pay-owed></p>
                <x-ui.money-input name="amount" id="customer-pay-amount" label="Amount" :required="true" />
                <x-ui.select name="payment_method" id="customer-pay-method" label="Paid with" :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank', 'card' => 'Card']" />
                <p class="ub-cash-note" data-cash-note aria-live="polite"></p>
                <x-ui.input name="reference" id="customer-pay-reference" label="Reference" maxlength="60" hint="Optional. Example: the Mobile Money transaction ID." />
                <x-ui.textarea name="notes" id="customer-pay-notes" label="Note" :rows="2" hint="Optional. Maximum 255 characters." />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Back</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="check">Record payment</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endcan

    @can('customers.toggle')
        <x-ui.modal id="customer-toggle" title="Deactivate customer" size="sm">
            <form class="ub-stack" data-ub-api="POST customers/{{ $customer->id }}/toggle" data-ub-success="event" data-customer-toggle-form novalidate>
                <x-ui.form-alert />
                <p data-customer-toggle-text></p>
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" data-customer-toggle-submit>Deactivate</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</x-layouts.app>
