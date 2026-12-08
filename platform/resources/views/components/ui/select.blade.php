@props(['name', 'label', 'options' => [], 'id' => null, 'value' => null, 'placeholder' => null, 'hint' => null, 'error' => null, 'required' => false])
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required">
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->class('ub-select') }} @if ($required) required @endif
        @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
</x-ui.field>
