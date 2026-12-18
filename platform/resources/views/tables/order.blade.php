{{--
    D-105 "Take an order" (WAITER_AREAS_PROPOSAL.md §4c): products first, then the table. The round is
    kept in the page until it is sent; POST tables/orders then opens the tab if the table has none, adds
    the lines and serves them in one transaction, with one idempotency key per attempt. A waiter's table
    list holds only their tables (GET tables answers only those); the server checks the table again.
    Prices are a preview; the bill shows what the server records. No costs are shown.
--}}
<x-layouts.app title="Take an order" :wide="true">
    <x-slot:head>@vite('resources/js/pages/table-order.js')</x-slot:head>

    <div class="ub-pos-page" data-ub-table-order data-ub-offline-ready="Orders">
        <header class="ub-pos-bar">
            <h1 class="ub-pos-bar__title">Take an order</h1>
            <x-ui.button size="sm" variant="tertiary" icon="layout-grid" href="{{ route('web.tables.index') }}">Tables</x-ui.button>
        </header>
        <x-ui.alert variant="warning" title="You are offline" :live="true" data-order-offline hidden>
            You can keep taking orders. They are saved on this device and sent when the connection is back. The table list is the last one this device received.
        </x-ui.alert>
        <x-ui.alert variant="warning" title="No tables are given to you yet" data-order-no-tables hidden>
            <p>Ask the manager to put you on an area or a table in Floor setup. Until then you cannot send orders.</p>
        </x-ui.alert>

        <div class="ub-pos">
            @include('pos.partials.catalogue')

            <aside class="ub-order" aria-labelledby="order-title" data-order-panel>
                <div class="ub-order__head">
                    <h2 id="order-title" class="ub-order__title">Round <span class="ub-badge ub-num" data-order-count>0</span></h2>
                    <x-ui.button variant="tertiary" size="sm" icon="trash-2" data-order-clear disabled>Clear</x-ui.button>
                </div>
                <ul class="ub-order__lines" data-order-lines aria-label="Items in this round"></ul>
                <p class="ub-order__empty" data-order-empty>Tap the products the guests ask for. Then choose the table and send the order.</p>

                <dl class="ub-order__totals">
                    <div class="ub-order__grand"><dt>Round total</dt><dd class="ub-num" data-order-total>0 RWF</dd></div>
                </dl>

                <div class="ub-order__section ub-stack ub-stack--sm">
                    <div class="ub-field">
                        <label class="ub-field__label" for="order-table">Table <span class="ub-field__req" aria-hidden="true">*</span></label>
                        <select id="order-table" class="ub-select" data-order-table aria-describedby="order-table-hint" disabled>
                            <option value="">Loading tables…</option>
                        </select>
                        <p class="ub-field__hint" id="order-table-hint" data-order-table-hint>Only your tables are listed.</p>
                    </div>
                </div>

                <div class="ub-order__pay">
                    <x-ui.form-alert />
                    <x-ui.button variant="primary" size="xl" :block="true" icon="concierge-bell" data-order-send disabled>Send order</x-ui.button>
                    <p class="ub-muted" data-order-note>Sending puts the round on the table's bill and takes it from stock. The cashier takes the payment.</p>
                </div>
            </aside>
        </div>
    </div>

    <template id="order-line">
        <li class="ub-order-line">
            <div class="ub-order-line__text">
                <span class="ub-order-line__name" data-field="name"></span>
                <span class="ub-order-line__meta ub-num" data-field="meta"></span>
            </div>
            <div class="ub-stepper ub-stepper--compact">
                <button type="button" class="ub-stepper__btn" data-order-step="-1"><x-ui.icon name="minus" size="sm" /><span class="ub-visually-hidden" data-field="dec"></span></button>
                <label class="ub-visually-hidden" data-order-qty-label></label>
                <input type="number" inputmode="numeric" min="1" max="100000" step="1" class="ub-input" data-order-qty>
                <button type="button" class="ub-stepper__btn" data-order-step="1"><x-ui.icon name="plus" size="sm" /><span class="ub-visually-hidden" data-field="inc"></span></button>
            </div>
            <span class="ub-order-line__total ub-num" data-field="total"></span>
            <button type="button" class="ub-btn ub-btn--tertiary ub-btn--sm ub-btn--icon" data-order-remove><x-ui.icon name="x" size="sm" /><span class="ub-visually-hidden" data-field="remove"></span></button>
        </li>
    </template>
    @include('pos.partials.templates')
</x-layouts.app>
