@props(['name', 'legend', 'options' => [], 'value' => null, 'variant' => 'list', 'hint' => null, 'error' => null, 'disabled' => []])
{{-- options: value => label, or value => [label, hint]. variant "segmented" = large cards (payment methods). --}}
@php
    $base = 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $describedBy = trim(($hint ? $base.'-hint ' : '').($error ? $base.'-error' : ''));
@endphp
<fieldset {{ $attributes->class('ub-fieldset') }} @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <legend class="ub-fieldset__legend">{{ $legend }}</legend>
    <div @class(['ub-segmented' => $variant === 'segmented', 'ub-choices' => $variant !== 'segmented'])>
        @foreach ($options as $optionValue => $option)
            @php([$optionLabel, $optionHint] = is_array($option) ? $option + [1 => null] : [$option, null])
            <label @class(['ub-segmented__option' => $variant === 'segmented', 'ub-check' => $variant !== 'segmented'])>
                <input type="radio" name="{{ $name }}" value="{{ $optionValue }}" @checked((string) $value === (string) $optionValue)
                    @disabled(in_array($optionValue, $disabled, true)) @if ($error) aria-invalid="true" @endif>
                <span>{{ $optionLabel }}</span>
                @if ($optionHint)<span class="ub-segmented__hint">{{ $optionHint }}</span>@endif
            </label>
        @endforeach
    </div>
    @if ($hint)<p class="ub-field__hint" id="{{ $base }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="ub-field__error" id="{{ $base }}-error"><x-ui.icon name="circle-alert" size="sm" /> <span>{{ $error }}</span></p>@endif
</fieldset>
