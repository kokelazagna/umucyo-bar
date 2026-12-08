{{-- Templates and the unit picker shared by the POS and the table tab (lib/catalogue.js, lib/payment-panel.js). --}}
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
