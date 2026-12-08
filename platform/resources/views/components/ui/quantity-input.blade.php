@props(['name', 'label', 'id' => null, 'value' => 1, 'min' => 0, 'max' => null, 'unit' => null, 'hint' => null, 'error' => null])
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($unit ? $id.'-unit ' : '').($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error">
    <div class="ub-stepper" data-ub-stepper>
        <button type="button" class="ub-stepper__btn" data-step="-1" aria-label="Decrease {{ $label }}"><x-ui.icon name="minus" size="sm" /></button>
        <input type="number" inputmode="numeric" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" min="{{ $min }}" @if ($max !== null) max="{{ $max }}" @endif step="1"
            {{ $attributes->class('ub-input') }} @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        <button type="button" class="ub-stepper__btn" data-step="1" aria-label="Increase {{ $label }}"><x-ui.icon name="plus" size="sm" /></button>
        @if ($unit)<span class="ub-stepper__unit" id="{{ $id }}-unit">{{ $unit }}</span>@endif
    </div>
</x-ui.field>
