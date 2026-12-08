@props(['name', 'label', 'id' => null, 'checked' => false, 'disabled' => false, 'hint' => null])
{{-- Only for settings that take effect at once. --}}
@php($id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name))
<div class="ub-field">
    <label class="ub-switch" for="{{ $id }}">
        <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" {{ $attributes }} @checked($checked) @disabled($disabled)
            @if ($hint) aria-describedby="{{ $id }}-hint" @endif>
        <span>{{ $label }}</span>
    </label>
    @if ($hint)<p class="ub-field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
</div>
