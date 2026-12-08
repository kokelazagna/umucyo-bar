@props(['id', 'label', 'hint' => null, 'error' => null, 'required' => false, 'labelHidden' => false])
{{-- Wrapper for a custom control. The control must set aria-describedby="{id}-hint {id}-error" when they exist. --}}
<div {{ $attributes->class('ub-field') }}>
    <label for="{{ $id }}" @class(['ub-field__label', 'ub-visually-hidden' => $labelHidden])>{{ $label }}@if ($required) <span class="ub-field__required" aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if ($hint)<p class="ub-field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="ub-field__error" id="{{ $id }}-error"><x-ui.icon name="circle-alert" size="sm" /> <span>{{ $error }}</span></p>@endif
</div>
