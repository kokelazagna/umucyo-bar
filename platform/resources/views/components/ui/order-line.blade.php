@props(['name', 'quantity' => 1, 'price', 'unit' => null, 'id'])
{{-- One line of the current POS order: quantity stepper, line total, remove. Totals are recalculated by the server at checkout. --}}
<li {{ $attributes->class('ub-order-line') }}>
    <div class="ub-order-line__text">
        <span class="ub-order-line__name">{{ $name }}</span>
        <span class="ub-order-line__meta ub-num">@money($price)@if ($unit) · {{ $unit }}@endif</span>
    </div>
    <div class="ub-stepper ub-stepper--compact" data-ub-stepper>
        <button type="button" class="ub-stepper__btn" data-step="-1" aria-label="Decrease {{ $name }}"><x-ui.icon name="minus" size="sm" /></button>
        <label for="{{ $id }}" class="ub-visually-hidden">Quantity of {{ $name }}</label>
        <input type="number" inputmode="numeric" id="{{ $id }}" value="{{ $quantity }}" min="1" step="1" class="ub-input">
        <button type="button" class="ub-stepper__btn" data-step="1" aria-label="Increase {{ $name }}"><x-ui.icon name="plus" size="sm" /></button>
    </div>
    <span class="ub-order-line__total ub-num">@money($price * $quantity)</span>
    <x-ui.button variant="tertiary" size="sm" icon="x" label="Remove {{ $name }}" />
</li>
