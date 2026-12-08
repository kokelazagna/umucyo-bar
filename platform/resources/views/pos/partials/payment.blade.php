{{--
    Payment panel shared by the POS checkout and the tab settlement (resources/js/lib/payment-panel.js).
    A customer is recorded only while part of the amount stays unpaid (debt, D-071); fully paid = walk-in.
    Props: $canCustomers (pick a registered customer), $canDiscount (credit-limit override, manager).
--}}
<div class="ub-order__section" data-pos-payments-section>
    <div class="ub-row ub-row--between">
        <h3 class="ub-order__subtitle">Payment</h3>
        <x-ui.button size="sm" variant="tertiary" icon="plus" data-pos-add-payment>Split payment</x-ui.button>
    </div>
    <div class="ub-stack ub-stack--sm" data-pos-payments></div>
    <p class="ub-order__balance ub-num" data-pos-balance aria-live="polite"></p>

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
        <div data-pos-override-box hidden>
            <x-ui.checkbox name="pos_override" id="pos-override" label="Authorize over the credit limit" data-pos-override />
        </div>
    @endif
</div>
