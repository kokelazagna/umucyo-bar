@props(['name', 'label', 'id' => null, 'value' => null, 'hint' => null, 'error' => null, 'required' => false, 'currency' => 'RWF'])
{{-- Right-aligned, tabular, suffix outside the editable text. The server validates the amount. --}}
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim($id.'-cur '.($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required">
    <div class="ub-affix" @if ($error) data-invalid @endif>
        <input type="text" inputmode="decimal" autocomplete="off" id="{{ $id }}" name="{{ $name }}" @if ($value !== null) value="{{ $value }}" @endif
            {{ $attributes->class('ub-input') }} @if ($required) required @endif @if ($error) aria-invalid="true" @endif
            aria-describedby="{{ $describedBy }}">
        <span class="ub-affix__text" id="{{ $id }}-cur">{{ $currency }}</span>
    </div>
</x-ui.field>
