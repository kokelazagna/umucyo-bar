{{--
    F4b new purchase (legacy purchases/create): POST purchases. The server reads and checks the whole form
    (PurchaseInput: supplier or a new one by name, date not in the future, lines with an active product,
    one of its units, quantity 1–100000 and cost ≥ 0, amount paid ≤ total) and computes every total.
    The line totals here are previews. The purchase is saved as a draft: stock comes in when it is
    confirmed on its page. A cash "amount paid now" comes out of the open cash session (B6).
--}}
<x-layouts.app title="New purchase">
    <x-slot:head>@vite('resources/js/pages/purchases.js')</x-slot:head>

    <div class="ub-stack" data-ub-purchase-form data-can-cash="{{ Gate::allows('cash.operate') ? '1' : '0' }}">
        <x-ui.breadcrumbs :items="['Purchases' => route('web.purchases.index'), 'New purchase' => null]" />
        <x-ui.page-header title="New purchase" description="Saved as a draft. Stock comes in when you confirm it, once the goods have arrived." />

        <form class="ub-stack" data-purchase-form novalidate aria-busy="true">
            <x-ui.form-alert />

            <x-ui.card title="Supplier and date">
                <div class="ub-form-grid ub-form-grid--2">
                    <x-ui.select name="supplier_id" id="purchase-supplier" label="Supplier" :required="true" placeholder="Choose a supplier" data-purchase-suppliers />
                    <x-ui.input type="date" name="purchase_date" id="purchase-date" label="Purchase date" :required="true" data-purchase-date />
                    <div data-purchase-other hidden>
                        <x-ui.input name="supplier_other" id="purchase-supplier-other" label="New supplier name" maxlength="120" hint="Added to your suppliers with this purchase." />
                    </div>
                    <x-ui.input name="notes" id="purchase-notes" label="Notes" maxlength="255" />
                </div>
            </x-ui.card>

            <x-ui.card title="Items" description="Cost per unit bought (per crate if you buy crates). Stock is counted in the base unit.">
                <div class="ub-stack ub-stack--sm">
                    <ul class="ub-purchase-lines" data-purchase-lines aria-label="Purchase items"></ul>
                    <p class="ub-field__error" id="purchase-items-error" data-purchase-items-error data-static hidden></p>
                    <div class="ub-purchase-lines__foot">
                        <x-ui.button size="sm" icon="plus" data-purchase-line-add>Add an item</x-ui.button>
                        <p class="ub-purchase-total">Total (preview): <strong class="ub-num" data-purchase-total>0 RWF</strong></p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Payment now" description="Optional. Pay the rest later from the purchase page.">
                <div class="ub-form-grid ub-form-grid--2">
                    <x-ui.money-input name="amount_paid" id="purchase-paid" label="Amount paid now" value="0" />
                    <x-ui.select name="payment_method" id="purchase-method" label="Payment method" :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank', 'card' => 'Card']" />
                </div>
                <p class="ub-cash-note" data-cash-note aria-live="polite">Cash is taken from the open cash session.</p>
            </x-ui.card>

            <div class="ub-form-actions ub-form-actions--page">
                <x-ui.button href="{{ route('web.purchases.index') }}">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check" data-purchase-save>Save draft purchase</x-ui.button>
            </div>
        </form>
    </div>

    <template id="purchase-line">
        <li class="ub-purchase-line">
            <div class="ub-field ub-purchase-line__product">
                <label class="ub-field__label" data-label="product">Product</label>
                <select class="ub-select" data-line="product"><option value="">Choose a product</option></select>
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-label="unit">Unit</label>
                <select class="ub-select" data-line="unit"></select>
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-label="quantity">Quantity</label>
                <input class="ub-input ub-num" type="number" min="1" max="100000" step="1" inputmode="numeric" data-line="quantity">
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-label="cost">Unit cost (RWF)</label>
                <input class="ub-input ub-num" type="text" inputmode="decimal" autocomplete="off" data-line="cost">
            </div>
            <p class="ub-purchase-line__total ub-num"><span class="ub-muted">Line</span> <span data-line="total">–</span><span class="ub-muted ub-cell-sub" data-line="base"></span></p>
            <x-ui.button size="sm" variant="tertiary" icon="x" data-line-remove>Remove</x-ui.button>
        </li>
    </template>
</x-layouts.app>
