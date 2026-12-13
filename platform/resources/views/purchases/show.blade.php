{{--
    F4b purchase page (legacy purchases/show). Data from GET purchases/{id}: header, totals and lines as
    the server saved them. Actions, each a confirmation, each checked again by the server:
      Confirm (draft only)  POST purchases/{id}/confirm: stock in at the line's cost per base unit,
                            weighted average cost updated, cannot be undone.
      Record payment        POST purchases/{id}/pay {amount ≤ balance, payment_method}; cash from the
                            open cash session. No client_id (F4-1): locked while saving, a lost answer
                            reloads the purchase instead of retrying.
      Cancel                POST purchases/{id}/cancel {reason 3–255}: a confirmed purchase takes its stock
                            back out (refused if it was already sold). The purchase is kept, never deleted.
--}}
<x-layouts.app :title="$purchase->reference_no">
    <x-slot:head>@vite('resources/js/pages/purchases.js')</x-slot:head>

    <div class="ub-stack" data-ub-purchase="{{ $purchase->id }}" data-can-cash="{{ Gate::allows('cash.operate') ? '1' : '0' }}">
        <x-ui.breadcrumbs :items="['Purchases' => route('web.purchases.index'), $purchase->reference_no => null]" />
        <x-ui.page-header :title="$purchase->reference_no" description="Purchase from a supplier: its items, totals and payments.">
            <x-slot:actions>
                <span class="ub-badge ub-badge--neutral" data-purchase-status></span>
                <span class="ub-badge ub-badge--neutral" data-purchase-payment hidden></span>
                <x-ui.button icon="printer" href="{{ route('web.purchases.invoice', $purchase->id) }}?print=1" data-purchase-print>Print invoice</x-ui.button>
                <x-ui.button icon="ban" data-ub-open="purchase-cancel" data-purchase-cancel-open hidden>Cancel purchase</x-ui.button>
                <x-ui.button icon="banknote" data-ub-open="purchase-pay" data-purchase-pay-open hidden>Record payment</x-ui.button>
                <x-ui.button variant="primary" icon="check" data-ub-open="purchase-confirm" data-purchase-confirm-open hidden>Confirm (goods arrived)</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.error-state title="The purchase could not be loaded" text="Check the connection, then try again." data-purchase-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-purchase-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>
        <x-ui.alert variant="info" data-purchase-draft-note hidden>This purchase is a draft: stock has not come in yet. Confirm it once the goods have arrived.</x-ui.alert>
        <x-ui.alert variant="warning" data-purchase-cancelled-note hidden><span data-purchase-cancelled-text></span></x-ui.alert>

        <div class="ub-stack" data-purchase-body aria-busy="true">
            <div class="ub-grid ub-purchase-figures" aria-label="Totals">
                @foreach (['total_cost' => 'Total', 'amount_paid' => 'Paid', 'balance' => 'Still owed'] as $key => $label)
                    <div class="ub-card ub-stat">
                        <p class="ub-stat__label">{{ $label }}</p>
                        <p class="ub-stat__value ub-num" data-purchase-sum="{{ $key }}"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                    </div>
                @endforeach
            </div>

            <div class="ub-detail">
                <div class="ub-detail__main">
                    <x-ui.card title="Items" :flush="true" data-table-filter>
                        @include('partials.table-search', ['name' => 'purchase_items_q', 'label' => 'items of this purchase', 'placeholder' => 'Product or unit'])
                        <x-ui.table caption="Items of this purchase" :caption-hidden="true" body="data-purchase-items">
                            <x-slot:head>
                                <x-ui.th>Product</x-ui.th>
                                <x-ui.th :numeric="true">Quantity</x-ui.th>
                                <x-ui.th :numeric="true" class="ub-hide-narrow">Stock in</x-ui.th>
                                <x-ui.th :numeric="true" class="ub-hide-narrow">Unit cost</x-ui.th>
                                <x-ui.th :numeric="true">Total</x-ui.th>
                            </x-slot:head>
                        </x-ui.table>
                        <p class="ub-card__body ub-muted" data-table-empty hidden>No item matches this search.</p>
                    </x-ui.card>
                </div>
                <div class="ub-detail__side">
                    <x-ui.card title="Details">
                        <dl class="ub-kv" data-purchase-details>
                            <dt>Supplier</dt><dd><a class="ub-link" data-field="supplier"></a><span class="ub-muted ub-cell-sub" data-field="supplier_sub"></span></dd>
                            <dt>Purchase date</dt><dd class="ub-num" data-field="date"></dd>
                            <dt>Recorded by</dt><dd data-field="created"></dd>
                            <dt data-when="confirmed">Confirmed</dt><dd data-when="confirmed" data-field="confirmed"></dd>
                            <dt data-when="cancelled">Cancelled</dt><dd data-when="cancelled" data-field="cancelled"></dd>
                            <dt data-when="notes">Notes</dt><dd data-when="notes" data-field="notes"></dd>
                        </dl>
                    </x-ui.card>
                </div>
            </div>
        </div>
    </div>

    <template id="purchase-item-row">
        <tr>
            <td class="ub-cell-main"><span data-field="product"></span><span class="ub-muted ub-cell-sub" data-field="code"></span></td>
            <td class="ub-num ub-nowrap" data-field="quantity"></td>
            <td class="ub-num ub-nowrap ub-hide-narrow" data-field="base"></td>
            <td class="ub-num ub-hide-narrow" data-field="cost"></td>
            <td class="ub-num" data-field="total"></td>
        </tr>
    </template>

    <x-ui.modal id="purchase-confirm" title="Confirm purchase" size="sm">
        <form class="ub-stack" data-purchase-action="confirm" novalidate>
            <x-ui.form-alert />
            <p>The goods have arrived. Confirming adds them to stock and updates the average cost. It cannot be undone; a mistake is corrected by cancelling the purchase.</p>
            <ul class="ub-purchase-stock" data-purchase-confirm-list></ul>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Back</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Confirm and add to stock</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="purchase-pay" title="Record payment" size="sm">
        <form class="ub-stack" data-purchase-action="pay" novalidate>
            <x-ui.form-alert />
            <p class="ub-muted" data-purchase-pay-owed></p>
            <x-ui.money-input name="amount" id="pay-amount" label="Amount" :required="true" />
            <x-ui.select name="payment_method" id="pay-method" label="Payment method" :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank', 'card' => 'Card']" />
            <p class="ub-cash-note" data-cash-note aria-live="polite">Cash is taken from the open cash session.</p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Back</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Record payment</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="purchase-cancel" title="Cancel purchase" size="sm">
        <form class="ub-stack" data-purchase-action="cancel" novalidate>
            <x-ui.form-alert />
            <p data-purchase-cancel-text></p>
            <x-ui.textarea name="reason" id="cancel-reason" label="Reason" :required="true" :rows="2" hint="3 to 255 characters." />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Back</x-ui.button>
                <x-ui.button type="submit" variant="danger" icon="ban">Cancel purchase</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
