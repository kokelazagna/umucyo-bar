@props(['name', 'label', 'id' => null, 'value' => '1', 'checked' => false, 'disabled' => false, 'hint' => null])
@php($id ??= 'f-'.str_replace(['[', ']', '.'], '-', $name).'-'.$value)
<div class="ub-field">
    <label class="ub-check" for="{{ $id }}">
        <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" {{ $attributes }} @checked($checked) @disabled($disabled)
            @if ($hint) aria-describedby="{{ $id }}-hint" @endif>
        <span>{{ $label }}</span>
    </label>
    @if ($hint)<p class="ub-field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
</div>
