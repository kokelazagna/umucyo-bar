{{--
    New stock adjustment (POST stock/adjustments; legacy stock/adjust). The server checks everything again:
    the unit of the product, quantity × units = base quantity, never below zero, the reason (3–255) and
    the type's direction (damaged, expired, missing: decrease; returned: increase; correction: either).
    The preview line is only a preview. There is no client_id on this endpoint (F4-1): the button locks
    while saving and a lost answer reloads the list instead of retrying.
--}}
<x-ui.modal id="stock-adjust" title="New stock adjustment" description="Every change is recorded in the movements with the new balance.">
    <form class="ub-stack" data-adjust-form novalidate>
        <x-ui.form-alert />
        <div class="ub-form-grid ub-form-grid--2">
            <x-ui.select name="product_id" id="adjust-product" label="Product" :required="true" placeholder="Choose a product" data-adjust-products />
            <x-ui.select name="unit_id" id="adjust-unit" label="Unit" :required="true" data-adjust-units />
            <x-ui.select name="type" id="adjust-type" label="Type" :required="true"
                :options="['damaged' => 'Damaged (removes)', 'expired' => 'Expired (removes)', 'missing' => 'Missing (removes)', 'returned' => 'Returned (adds)', 'correction' => 'Correction (adds or removes)']" />
            <x-ui.select name="direction" id="adjust-direction" label="Direction" :options="['decrease' => 'Remove from stock', 'increase' => 'Add to stock']" data-adjust-direction />
            <x-ui.input type="number" name="quantity" id="adjust-quantity" label="Quantity" :required="true" min="1" max="1000000" step="1" inputmode="numeric" />
        </div>
        <x-ui.textarea name="reason" id="adjust-reason" label="Reason" :required="true" :rows="2" hint="3 to 255 characters, e.g. “2 bottles broken during delivery”." />
        <p class="ub-adjust-preview" data-adjust-preview aria-live="polite" hidden></p>
        <div class="ub-form-actions">
            <x-ui.button data-ub-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="check" data-adjust-submit>Save adjustment</x-ui.button>
        </div>
    </form>
</x-ui.modal>
