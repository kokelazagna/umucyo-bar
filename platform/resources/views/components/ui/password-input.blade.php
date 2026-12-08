@props(['name', 'label', 'id' => null, 'hint' => null, 'error' => null, 'required' => false, 'autocomplete' => 'current-password'])
{{-- Password with a show/hide toggle (aria-pressed). Never pre-filled. --}}
@php
    $id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-ui.field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required">
    <div class="ub-affix" data-ub-password>
        <input type="password" id="{{ $id }}" name="{{ $name }}" autocomplete="{{ $autocomplete }}" spellcheck="false"
            {{ $attributes->class('ub-input') }} @if ($required) required @endif @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        <button type="button" class="ub-affix__btn" aria-pressed="false" aria-controls="{{ $id }}" data-ub-password-toggle>
            <x-ui.icon name="eye" size="sm" /><span class="ub-visually-hidden">Show password</span>
        </button>
    </div>
</x-ui.field>
