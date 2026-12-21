{{--
    F2a printable receipt (legacy sale/receipt). Always light, no shell. The figures come from
    GET sales/{id}; ?print=1 opens the print dialog once the receipt is filled in.
--}}
<x-layouts.print :title="'Receipt '.$sale->receipt_no" :organization="$shell['organization']['name'] ?? null">
    <x-slot:head>@vite('resources/js/pages/sales.js')</x-slot:head>

    <div class="ub-receipt" data-ub-receipt="{{ $sale->id }}">
        <p class="ub-muted ub-no-print" data-receipt-loading>Loading the receipt…</p>
        <p class="ub-alert ub-alert--danger" role="alert" data-receipt-error hidden>The receipt could not be loaded. Check the connection and reload the page.</p>
        <div data-receipt-body hidden>
            <dl class="ub-receipt__meta ub-num">
                <div><dt>Receipt</dt><dd data-field="receipt"></dd></div>
                <div><dt>Date</dt><dd data-field="date"></dd></div>
                <div data-receipt-offline hidden><dt>Sold at</dt><dd data-field="offline"></dd></div>
                <div><dt>Served by</dt><dd data-field="seller"></dd></div>
                <div data-receipt-customer><dt>Customer</dt><dd data-field="customer"></dd></div>
            </dl>
            <p class="ub-receipt__grand" data-receipt-cancelled hidden>CANCELLED</p>
            <table>
                <caption class="ub-visually-hidden">Items</caption>
                <thead><tr><th scope="col">Item</th><th scope="col" class="ub-num">Amount</th></tr></thead>
                <tbody data-receipt-lines></tbody>
            </table>
            <dl class="ub-receipt__totals ub-num">
                <div><dt>Subtotal</dt><dd data-field="subtotal"></dd></div>
                <div data-receipt-discount><dt>Discount</dt><dd data-field="discount"></dd></div>
                <div class="ub-receipt__grand"><dt>Total</dt><dd data-field="total"></dd></div>
                <div><dt>Paid</dt><dd data-field="paid"></dd></div>
                <div data-receipt-credit><dt>On credit</dt><dd data-field="credit"></dd></div>
            </dl>
            <div data-receipt-payments class="ub-receipt__totals ub-num"></div>
            <p class="ub-receipt__foot">{{ \App\Models\OrganizationProfile::query()->value('receipt_note') ?: 'Thank you!' }}</p>
        </div>
        <div class="ub-row ub-no-print">
            <x-ui.button variant="primary" icon="printer" data-receipt-print>Print</x-ui.button>
            <x-ui.button href="{{ route('web.sales.show', $sale->id) }}">Back to the sale</x-ui.button>
        </div>
    </div>
    <template id="receipt-line">
        <tr><td><span data-field="name"></span><br><span class="ub-muted ub-num" data-field="detail"></span></td><td class="ub-num" data-field="amount"></td></tr>
    </template>
</x-layouts.print>
