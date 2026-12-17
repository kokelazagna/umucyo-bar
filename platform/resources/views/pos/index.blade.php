{{--
    F2a point of sale (D-067/D-068). Tablet first. The page is a frame: the catalogue comes from
    GET pos/products (cached in memory, search and filters run locally), the sale is saved by
    POST sales with one idempotency key per attempt. Totals shown before saving are a preview;
    the server computes and returns the saved figures. Abilities only decide what is shown;
    the API checks every call again. Catalogue, payment panel and cash session are partials
    shared with the table tab (F2b).
--}}
@php
    $canDiscount = Gate::allows('sales.discount');     // discount and credit-limit override (manager)
    $canCustomers = Gate::allows('customers.manage');  // pick a registered customer (credit sales)
@endphp
<x-layouts.app title="Point of sale" :wide="true">
    <x-slot:head>@vite('resources/js/pages/pos.js')</x-slot:head>

    <div class="ub-pos-page" data-ub-pos data-ub-offline-ready data-can-discount="{{ $canDiscount ? '1' : '0' }}" data-can-customers="{{ $canCustomers ? '1' : '0' }}">
        <header class="ub-pos-bar">
            <h1 class="ub-pos-bar__title">Point of sale</h1>
            <div class="ub-pos-bar__status">
                <span class="ub-badge" data-pos-session-badge><span class="ub-badge__dot" aria-hidden="true"></span><span data-pos-session-text>Checking cash session…</span></span>
                <span class="ub-badge ub-badge--danger" data-pos-offline-badge hidden><x-ui.icon name="wifi-off" size="sm" /> Offline</span>
            </div>
            <x-ui.button size="sm" variant="tertiary" icon="refresh-cw" data-pos-refresh>Refresh products</x-ui.button>
        </header>

        @include('pos.partials.cash-session')
        <x-ui.alert variant="warning" title="You are offline" :live="true" data-pos-offline hidden>
            You can keep selling. Sales paid in full by cash or Mobile Money are saved on this device and sent when the connection is back. Credit, card and bank need the connection.
        </x-ui.alert>

        <div class="ub-pos">
            @include('pos.partials.catalogue')

            <aside class="ub-order" aria-labelledby="pos-order-title" data-pos-order>
                <div class="ub-order__head">
                    <h2 id="pos-order-title" class="ub-order__title">Current order <span class="ub-badge ub-num" data-pos-count-badge>0</span></h2>
                    <x-ui.button variant="tertiary" size="sm" icon="trash-2" data-pos-clear disabled>Clear</x-ui.button>
                </div>
                <ul class="ub-order__lines" data-pos-lines aria-label="Items in this order"></ul>
                <p class="ub-order__empty" data-pos-empty>No items yet. Tap a product to add it.</p>

                @if ($canDiscount)
                    <div class="ub-order__section">
                        <x-ui.money-input name="pos_discount" id="pos-discount" label="Discount" hint="Manager only. Checked again when the sale is saved." data-pos-discount />
                    </div>
                @endif

                <dl class="ub-order__totals">
                    <div><dt>Items</dt><dd data-pos-items>0</dd></div>
                    <div><dt>Subtotal</dt><dd data-pos-subtotal>0 RWF</dd></div>
                    <div data-pos-discount-row hidden><dt>Discount</dt><dd data-pos-discount-total>0 RWF</dd></div>
                    <div class="ub-order__grand"><dt>Total</dt><dd data-pos-total>0 RWF</dd></div>
                </dl>
                <p class="ub-order__note"><x-ui.icon name="info" size="sm" /> Preview. The saved receipt shows the amounts the server records.</p>

                @include('pos.partials.payment')

                <div class="ub-order__pay">
                    <x-ui.form-alert />
                    <x-ui.button variant="primary" size="xl" :block="true" icon="banknote" data-pos-charge disabled>Charge</x-ui.button>
                </div>
            </aside>
        </div>
    </div>

    {{-- Order line template (markup of x-ui.order-line); the shared templates follow. --}}
    <template id="pos-line">
        <li class="ub-order-line">
            <div class="ub-order-line__text">
                <span class="ub-order-line__name" data-field="name"></span>
                <span class="ub-order-line__meta ub-num" data-field="meta"></span>
            </div>
            <div class="ub-stepper ub-stepper--compact">
                <button type="button" class="ub-stepper__btn" data-pos-step="-1"><x-ui.icon name="minus" size="sm" /><span class="ub-visually-hidden" data-field="dec"></span></button>
                <label class="ub-visually-hidden" data-pos-qty-label></label>
                <input type="number" inputmode="numeric" min="1" max="100000" step="1" class="ub-input" data-pos-qty>
                <button type="button" class="ub-stepper__btn" data-pos-step="1"><x-ui.icon name="plus" size="sm" /><span class="ub-visually-hidden" data-field="inc"></span></button>
            </div>
            <span class="ub-order-line__total ub-num" data-field="total"></span>
            <button type="button" class="ub-btn ub-btn--tertiary ub-btn--sm ub-btn--icon" data-pos-remove><x-ui.icon name="x" size="sm" /><span class="ub-visually-hidden" data-field="remove"></span></button>
        </li>
    </template>
    @include('pos.partials.templates')

    <x-ui.modal id="pos-kept" title="Saved on this device" size="sm" role="dialog">
        <div class="ub-stack">
            <p class="ub-done"><x-ui.icon name="cloud-upload" size="lg" /><span>The sale is sent when the connection is back. Print the receipt then, from Sales.</span></p>
            <dl class="ub-kv ub-num"><dt>Total</dt><dd data-pos-kept="total"></dd></dl>
        </div>
        <x-slot:footer><x-ui.button variant="primary" icon="plus" data-ub-close>New sale</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal id="pos-done" title="Sale saved" size="sm" role="dialog">
        <div class="ub-stack">
            <p class="ub-done"><x-ui.icon name="circle-check" size="lg" /><span>The sale is recorded. Hand over the receipt if the customer wants one.</span></p>
            <dl class="ub-kv ub-num">
                <dt>Receipt</dt><dd data-pos-done="receipt_no"></dd>
                <dt>Total</dt><dd data-pos-done="total_amount"></dd>
                <dt>Paid</dt><dd data-pos-done="amount_paid"></dd>
                <dt data-pos-done-credit>On credit</dt><dd data-pos-done-credit data-pos-done="credit_amount"></dd>
            </dl>
        </div>
        <x-slot:footer>
            <x-ui.button icon="printer" href="#" data-pos-done-print target="_blank" rel="noopener">Print receipt</x-ui.button>
            <x-ui.button variant="primary" icon="plus" data-ub-close data-pos-new-sale>New sale</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-layouts.app>
