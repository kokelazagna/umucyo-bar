@props(['name', 'label', 'id' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'error' => null, 'required' => false, 'labelHidden' => false])
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :label-hidden="$labelHidden">
    <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" @if ($value !== null) value="{{ $value }}" @endif
        {{ $attributes->class('ub-input') }}
        @if ($required) required @endif
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
</x-ui.field>
