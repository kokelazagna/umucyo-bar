{{--
    F2a sale detail (legacy sale/receipt + cancel). The route found $sale through the tenant-scoped
    model (404 for another organization); the lines, payments and figures come from GET sales/{id}.
    Cancelling posts to sales/{id}/cancel (manager); the backend reverses stock, cash and credit.
--}}
@php($canCancel = Gate::allows('cancel', $sale))
<x-layouts.app :title="'Sale '.$sale->receipt_no">
    <x-slot:head>@vite('resources/js/pages/sales.js')</x-slot:head>

    <x-ui.page-header :title="'Sale '.$sale->receipt_no">
        <x-slot:breadcrumbs><x-ui.breadcrumbs :items="['Sales' => route('web.sales.index'), $sale->receipt_no => null]" /></x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button icon="printer" href="{{ route('web.sales.receipt', $sale->id) }}?print=1" target="_blank" rel="noopener">Print receipt</x-ui.button>
            @if ($canCancel && $sale->getRawOriginal('status') === 'completed')
                <x-ui.button variant="danger-outline" icon="ban" data-ub-open="sale-cancel">Cancel sale</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div data-ub-sale="{{ $sale->id }}">
        <x-ui.skeleton :lines="6" :title="true" label="Loading the sale" data-sale-loading />
        <x-ui.error-state title="This sale could not be loaded" text="Check the connection, then try again." data-sale-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-sale-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-detail" data-sale-body hidden>
            <div class="ub-detail__main">
                <x-ui.alert variant="danger" title="This sale was cancelled" data-sale-cancelled hidden>
                    <span data-field="cancelled"></span>
                </x-ui.alert>
                <x-ui.card title="Items" :flush="true" data-table-filter>
                    @include('partials.table-search', ['name' => 'sale_items_q', 'label' => 'items sold', 'placeholder' => 'Product or unit'])
                    <x-ui.table caption="Items sold" :caption-hidden="true" data-sale-lines>
                        <x-slot:head>
                            <x-ui.th>Product</x-ui.th>
                            <x-ui.th :numeric="true">Quantity</x-ui.th>
                            <x-ui.th :numeric="true" class="ub-hide-narrow">Unit price</x-ui.th>
                            <x-ui.th :numeric="true">Amount</x-ui.th>
                        </x-slot:head>
                    </x-ui.table>
                    <p class="ub-card__body ub-muted" data-table-empty hidden>No item matches this search.</p>
                </x-ui.card>
                <x-ui.card title="Payments" :flush="true" data-table-filter>
                    @include('partials.table-search', ['name' => 'sale_payments_q', 'label' => 'payments', 'placeholder' => 'Method or reference'])
                    <x-ui.table caption="Payments received" :caption-hidden="true" data-sale-payments>
                        <x-slot:head>
                            <x-ui.th>Method</x-ui.th>
                            <x-ui.th class="ub-hide-narrow">Reference</x-ui.th>
                            <x-ui.th>Time</x-ui.th>
                            <x-ui.th :numeric="true">Amount</x-ui.th>
                        </x-slot:head>
                    </x-ui.table>
                    <p class="ub-card__body ub-muted" data-table-empty hidden>No payment matches this search.</p>
                    <p class="ub-card__body ub-muted" data-sale-no-payments hidden>No payment: the whole amount is on credit.</p>
                </x-ui.card>
            </div>
            <div class="ub-detail__side">
                <x-ui.card title="Summary">
                    <dl class="ub-totals ub-num">
                        <div><dt>Subtotal</dt><dd data-field="subtotal"></dd></div>
                        <div><dt>Discount</dt><dd data-field="discount"></dd></div>
                        <div class="ub-totals__grand"><dt>Total</dt><dd data-field="total"></dd></div>
                        <div><dt>Paid</dt><dd data-field="paid"></dd></div>
                        <div><dt>On credit</dt><dd data-field="credit"></dd></div>
                    </dl>
                </x-ui.card>
                <x-ui.card title="Details">
                    <dl class="ub-kv">
                        <dt>Status</dt><dd data-slot="status"></dd>
                        <dt>Date</dt><dd class="ub-num" data-field="date"></dd>
                        <dt data-sale-offline hidden>Made offline</dt><dd class="ub-num" data-field="offline" data-sale-offline hidden></dd>
                        <dt>Seller</dt><dd data-field="seller"></dd>
                        <dt data-sale-customer>Customer (on credit)</dt><dd data-field="customer" data-sale-customer></dd>
                    </dl>
                </x-ui.card>
            </div>
        </div>
    </div>

    <template id="sale-line">
        <tr>
            <td><span data-field="name"></span> <span class="ub-muted" data-field="unit"></span></td>
            <td class="ub-num" data-field="qty"></td>
            <td class="ub-num ub-hide-narrow" data-field="price"></td>
            <td class="ub-num" data-field="amount"></td>
        </tr>
    </template>
    <template id="sale-payment">
        <tr>
            <td data-field="method"></td>
            <td class="ub-hide-narrow" data-field="reference"></td>
            <td class="ub-num" data-field="time"></td>
            <td class="ub-num" data-field="amount"></td>
        </tr>
    </template>

    @if ($canCancel)
        <x-ui.modal id="sale-cancel" title="Cancel this sale?" description="Stock returns to inventory, cash and credit are reversed. The sale stays in the history as cancelled. This cannot be undone." size="sm">
            <form class="ub-stack" data-ub-api="POST sales/{{ $sale->id }}/cancel" data-ub-success="reload" novalidate>
                <x-ui.form-alert />
                <x-ui.textarea name="reason" id="sale-cancel-reason" label="Reason" :rows="3" :required="true" hint="3 to 255 characters. Saved in the audit log." />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close autofocus>Keep the sale</x-ui.button>
                    <x-ui.button type="submit" variant="danger" icon="ban">Cancel sale</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
