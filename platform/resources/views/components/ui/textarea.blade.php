@props(['name', 'label', 'id' => null, 'value' => null, 'hint' => null, 'error' => null, 'required' => false, 'rows' => 4])
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required">
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->class('ub-textarea') }} @if ($required) required @endif
        @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ $value }}</textarea>
</x-ui.field>
