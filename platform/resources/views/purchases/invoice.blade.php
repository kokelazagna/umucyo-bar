{{--
    F4b printable purchase invoice (A4), 2026-12-08 ("make sure when print invoice, is a professional
    invoice"). Always light, no shell. The figures come from GET purchases/{id}, exactly as the server
    saved them; ?print=1 opens the print dialog once the invoice is filled in.
--}}
<x-layouts.print :title="'Purchase invoice'" :organization="$shell['organization']['name'] ?? null">
    <x-slot:head>@vite('resources/js/pages/purchases.js')</x-slot:head>

    <article class="ub-invoice" data-ub-purchase-invoice="{{ $purchase->id }}">
        <p class="ub-muted ub-no-print" data-invoice-loading>Loading the invoice…</p>
        <p class="ub-alert ub-alert--danger" role="alert" data-invoice-error hidden>The invoice could not be loaded. Check the connection and reload the page.</p>

        <div data-invoice-body hidden>
            <p class="ub-invoice__stamp" data-invoice-cancelled hidden>Cancelled</p>

            <div class="ub-invoice__top">
                <section class="ub-invoice__party" aria-labelledby="invoice-supplier">
                    <h2 id="invoice-supplier" class="ub-invoice__label">Supplier</h2>
                    <p class="ub-invoice__name" data-field="supplier"></p>
                    <p data-field="business"></p>
                    <p class="ub-num" data-field="phone"></p>
                </section>
                <section class="ub-invoice__party" aria-labelledby="invoice-buyer">
                    <h2 id="invoice-buyer" class="ub-invoice__label">Bought by</h2>
                    <p class="ub-invoice__name">{{ $shell['organization']['name'] ?? '' }}</p>
                    <p data-field="recorded"></p>
                </section>
                <dl class="ub-invoice__meta ub-num">
                    <div><dt>Invoice no.</dt><dd data-field="reference"></dd></div>
                    <div><dt>Purchase date</dt><dd data-field="date"></dd></div>
                    <div><dt>Status</dt><dd data-field="status"></dd></div>
                    <div><dt>Payment</dt><dd data-field="payment"></dd></div>
                    <div data-invoice-when="confirmed"><dt>Received</dt><dd data-field="confirmed"></dd></div>
                </dl>
            </div>

            <div class="ub-invoice__scroll" role="region" aria-label="Invoice items" tabindex="0">
                <table class="ub-invoice__items">
                    <caption class="ub-visually-hidden">Items</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="ub-invoice__no">#</th>
                            <th scope="col">Description</th>
                            <th scope="col" class="ub-num">Quantity</th>
                            <th scope="col" class="ub-num">Unit cost</th>
                            <th scope="col" class="ub-num">Amount</th>
                        </tr>
                    </thead>
                    <tbody data-invoice-lines></tbody>
                </table>
            </div>

            <div class="ub-invoice__bottom">
                <div class="ub-invoice__notes">
                    <div data-invoice-when="notes">
                        <h2 class="ub-invoice__label">Notes</h2>
                        <p data-field="notes"></p>
                    </div>
                    <div data-invoice-when="cancelled">
                        <h2 class="ub-invoice__label">Cancellation</h2>
                        <p data-field="cancelled"></p>
                    </div>
                </div>
                <dl class="ub-invoice__totals ub-num">
                    <div><dt>Subtotal</dt><dd data-field="subtotal"></dd></div>
                    <div class="ub-invoice__total"><dt>Total</dt><dd data-field="total"></dd></div>
                    <div><dt>Amount paid</dt><dd data-field="paid"></dd></div>
                    <div class="ub-invoice__due"><dt>Balance due</dt><dd data-field="balance"></dd></div>
                </dl>
            </div>

            <div class="ub-invoice__sign">
                <p>Received by (name, signature)</p>
                <p>Supplier (name, signature)</p>
            </div>
            <p class="ub-invoice__foot">Amounts in Rwandan francs (RWF). Recorded in Umucyo Bar; the purchase is kept in the history and never deleted.</p>
        </div>

        <div class="ub-row ub-no-print ub-invoice__actions">
            <x-ui.button variant="primary" icon="printer" data-invoice-print>Print</x-ui.button>
            <x-ui.button href="{{ route('web.purchases.show', $purchase->id) }}">Back to the purchase</x-ui.button>
        </div>
    </article>

    <template id="invoice-line">
        <tr>
            <td class="ub-invoice__no ub-num" data-field="no"></td>
            <td><span class="ub-invoice__item" data-field="product"></span><span class="ub-muted ub-invoice__sub" data-field="detail"></span></td>
            <td class="ub-num" data-field="quantity"></td>
            <td class="ub-num" data-field="cost"></td>
            <td class="ub-num" data-field="amount"></td>
        </tr>
    </template>
</x-layouts.print>
