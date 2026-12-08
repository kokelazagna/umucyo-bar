{{--
    F2a point of sale (D-067/D-068). Tablet first. The page is a frame: the catalogue comes from
    GET pos/products (cached in memory, search and filters run locally), the sale is saved by
    POST sales with one idempotency key per attempt. Totals shown before saving are a preview;
    the server computes and returns the saved figures. Abilities only decide what is shown;
    the API checks every call again.
--}}
@php
    $canDiscount = Gate::allows('sales.discount');     // discount and credit-limit override (manager)
    $canCustomers = Gate::allows('customers.manage');  // pick a registered customer (credit sales)
@endphp
<x-layouts.app title="Point of sale" :wide="true">
    <x-slot:head>@vite('resources/js/pages/pos.js')</x-slot:head>

    <div class="ub-pos-page" data-ub-pos data-can-discount="{{ $canDiscount ? '1' : '0' }}" data-can-customers="{{ $canCustomers ? '1' : '0' }}">
        <header class="ub-pos-bar">
            <h1 class="ub-pos-bar__title">Point of sale</h1>
            <div class="ub-pos-bar__status">
                <span class="ub-badge" data-pos-session-badge><span class="ub-badge__dot" aria-hidden="true"></span><span data-pos-session-text>Checking cash session…</span></span>
                <span class="ub-badge ub-badge--danger" data-pos-offline-badge hidden><x-ui.icon name="wifi-off" size="sm" /> Offline</span>
            </div>
            <x-ui.button size="sm" variant="tertiary" icon="refresh-cw" data-pos-refresh>Refresh products</x-ui.button>
        </header>

        <x-ui.alert variant="warning" title="No cash session is open" data-pos-no-session hidden>
            <p>Every sale is recorded in an open cash session. Open one with the cash in the drawer to start selling.</p>
            <x-ui.button size="sm" variant="primary" icon="wallet" data-ub-open="pos-open-session">Open cash session</x-ui.button>
        </x-ui.alert>
        <x-ui.alert variant="danger" title="You are offline" :live="true" data-pos-offline hidden>
            Checkout is paused and this order is kept. You can complete it as soon as the connection is back.
        </x-ui.alert>

        <div class="ub-pos">
            <section class="ub-pos__catalogue" aria-labelledby="pos-products-title">
                <h2 id="pos-products-title" class="ub-visually-hidden">Products</h2>
                <form role="search" class="ub-search ub-search--lg" data-ub-search data-pos-search-form>
                    <label for="pos-q" class="ub-visually-hidden">Search products by name, code, brand or barcode</label>
                    <x-ui.icon name="search" size="sm" class="ub-search__icon" />
                    <input type="search" id="pos-q" name="q" placeholder="Search name, code or scan a barcode…" class="ub-input" autocomplete="off" enterkeyhint="search" data-pos-search>
                    <x-ui.button variant="tertiary" size="sm" icon="x" label="Clear search" class="ub-search__clear" data-ub-search-clear hidden />
                </form>
                <div class="ub-chips" role="group" aria-label="Categories" data-pos-categories></div>
                <p class="ub-muted ub-pos__count" data-pos-count></p>
                <p class="ub-visually-hidden" aria-live="polite" data-pos-live></p>
                <div class="ub-pos__tiles" data-pos-tiles aria-busy="true">
                    @for ($i = 0; $i < 8; $i++)<span class="ub-skeleton ub-skeleton--tile" aria-hidden="true"></span>@endfor
                </div>
                <x-ui.empty-state title="No products match" text="Try another name, code or category." variant="no-results" data-pos-no-results hidden />
                <x-ui.empty-state title="No products to sell yet" text="Products with a selling unit appear here once they are added in Products." data-pos-no-products hidden />
                <x-ui.error-state title="Products could not be loaded" text="Check the connection, then try again." data-pos-load-error hidden>
                    <x-slot:actions><x-ui.button icon="refresh-cw" data-pos-refresh>Try again</x-ui.button></x-slot:actions>
                </x-ui.error-state>
            </section>

            <aside class="ub-order" aria-labelledby="pos-order-title" data-pos-order>
                <div class="ub-order__head">
                    <h2 id="pos-order-title" class="ub-order__title">Current order <span class="ub-badge ub-num" data-pos-count-badge>0</span></h2>
                    <x-ui.button variant="tertiary" size="sm" icon="trash-2" data-pos-clear disabled>Clear</x-ui.button>
                </div>
                <ul class="ub-order__lines" data-pos-lines aria-label="Items in this order"></ul>
                <p class="ub-order__empty" data-pos-empty>No items yet. Tap a product to add it.</p>

                <div class="ub-order__section">
                    {{-- A customer is recorded only for a sale that leaves an unpaid amount (debt); fully paid sales stay walk-in. --}}
                    <div class="ub-stack ub-stack--sm" data-pos-customer hidden>
                        <h3 class="ub-fieldset__legend" id="pos-customer-title">Customer who owes the unpaid amount</h3>
                        @if ($canCustomers)
                            <div class="ub-stack ub-stack--sm" data-pos-customer-pick>
                                <div class="ub-field">
                                    <label for="pos-customer-q" class="ub-field__label">Find a customer</label>
                                    <input type="search" id="pos-customer-q" class="ub-input" autocomplete="off" placeholder="Name, phone or code" data-pos-customer-q
                                        aria-controls="pos-customer-results">
                                </div>
                                <ul class="ub-pick-list" id="pos-customer-results" data-pos-customer-results aria-label="Matching customers"></ul>
                                <div class="ub-picked" data-pos-customer-picked hidden>
                                    <div>
                                        <p class="ub-picked__name" data-field="name"></p>
                                        <p class="ub-muted ub-num" data-field="credit"></p>
                                    </div>
                                    <x-ui.button size="sm" variant="tertiary" data-pos-customer-change>Change</x-ui.button>
                                </div>
                            </div>
                        @else
                            <p class="ub-muted">Your role cannot sell on credit. Take the full amount.</p>
                        @endif
                    </div>
                    @if ($canDiscount)
                        <x-ui.money-input name="pos_discount" id="pos-discount" label="Discount" hint="Manager only. Checked again when the sale is saved." data-pos-discount />
                    @endif
                </div>

                <dl class="ub-order__totals">
                    <div><dt>Items</dt><dd data-pos-items>0</dd></div>
                    <div><dt>Subtotal</dt><dd data-pos-subtotal>0 RWF</dd></div>
                    <div data-pos-discount-row hidden><dt>Discount</dt><dd data-pos-discount-total>0 RWF</dd></div>
                    <div class="ub-order__grand"><dt>Total</dt><dd data-pos-total>0 RWF</dd></div>
                </dl>
                <p class="ub-order__note"><x-ui.icon name="info" size="sm" /> Preview. The saved receipt shows the amounts the server records.</p>

                <div class="ub-order__section" data-pos-payments-section>
                    <div class="ub-row ub-row--between">
                        <h3 class="ub-order__subtitle">Payment</h3>
                        <x-ui.button size="sm" variant="tertiary" icon="plus" data-pos-add-payment>Split payment</x-ui.button>
                    </div>
                    <div class="ub-stack ub-stack--sm" data-pos-payments></div>
                    <p class="ub-order__balance ub-num" data-pos-balance aria-live="polite"></p>
                    @if ($canDiscount)
                        <div data-pos-override-box hidden>
                            <x-ui.checkbox name="pos_override" id="pos-override" label="Authorize a sale over the credit limit" data-pos-override />
                        </div>
                    @endif
                </div>

                <div class="ub-order__pay">
                    <x-ui.form-alert />
                    <x-ui.button variant="primary" size="xl" :block="true" icon="banknote" data-pos-charge disabled>Charge</x-ui.button>
                </div>
            </aside>
        </div>
    </div>

    {{-- Templates cloned by pos.js (markup of x-ui.product-tile and x-ui.order-line). --}}
    <template id="pos-tile">
        <button type="button" class="ub-product-tile">
            <span class="ub-product-tile__name" data-field="name"></span>
            <span class="ub-product-tile__meta" data-field="meta"></span>
            <span class="ub-product-tile__foot">
                <span class="ub-product-tile__price ub-num" data-field="price"></span>
                <span class="ub-product-tile__stock" data-slot="stock"></span>
            </span>
        </button>
    </template>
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
    <template id="pos-payment">
        <div class="ub-pay-row">
            <div class="ub-field">
                <label class="ub-field__label" data-pos-label="method">Method</label>
                <select class="ub-select" data-pos-pay-method>
                    <option value="cash">Cash</option>
                    <option value="mobile_money">Mobile Money</option>
                    <option value="card">Card</option>
                    <option value="bank">Bank</option>
                </select>
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-pos-label="amount">Amount</label>
                <div class="ub-affix">
                    <input type="text" inputmode="decimal" autocomplete="off" class="ub-input ub-num" data-pos-pay-amount>
                    <span class="ub-affix__text">RWF</span>
                </div>
            </div>
            <div class="ub-field ub-pay-row__ref" data-pos-ref-field hidden>
                <label class="ub-field__label" data-pos-label="reference">Reference</label>
                <input type="text" maxlength="60" autocomplete="off" class="ub-input" placeholder="Transaction ID" data-pos-pay-ref>
            </div>
            <button type="button" class="ub-btn ub-btn--tertiary ub-btn--sm ub-btn--icon ub-pay-row__remove" data-pos-pay-remove><x-ui.icon name="x" size="sm" /><span class="ub-visually-hidden">Remove this payment</span></button>
        </div>
    </template>
    <template id="pos-customer-option">
        <li><button type="button" class="ub-pick-list__item"><span data-field="name"></span><span class="ub-muted ub-num" data-field="meta"></span></button></li>
    </template>

    <x-ui.modal id="pos-units" title="Choose a unit" size="sm">
        <p class="ub-muted" data-pos-units-product></p>
        <div class="ub-stack ub-stack--sm" data-pos-units></div>
    </x-ui.modal>
    <template id="pos-unit">
        <button type="button" class="ub-unit-choice">
            <span class="ub-unit-choice__name" data-field="name"></span>
            <span class="ub-unit-choice__price ub-num" data-field="price"></span>
            <span class="ub-muted ub-num" data-field="meta"></span>
        </button>
    </template>

    <x-ui.modal id="pos-open-session" title="Open cash session" description="Count the cash in the drawer before the first sale." size="sm">
        <form class="ub-stack" id="pos-open-session-form" data-ub-api="POST cash/sessions" data-ub-success="event" novalidate>
            <x-ui.form-alert />
            <x-ui.money-input name="opening_balance" id="pos-opening" label="Opening cash" :required="true" hint="The amount in the drawer now." />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="wallet">Open session</x-ui.button>
            </div>
        </form>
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
