@props(['id', 'label', 'icon' => null, 'iconOnly' => false, 'align' => 'end', 'variant' => 'secondary'])
{{-- Menu button: Enter/Space/ArrowDown open, arrows move, Esc closes and returns focus (dropdown.js). --}}
<div {{ $attributes->class('ub-dropdown') }} data-ub-dropdown>
    @if ($iconOnly)
        <x-ui.button :variant="$variant" :icon="$icon ?? 'ellipsis'" :label="$label" id="{{ $id }}-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $id }}-menu" />
    @else
        <x-ui.button :variant="$variant" :icon="$icon" icon-right="chevron-down" id="{{ $id }}-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $id }}-menu">{{ $label }}</x-ui.button>
    @endif
    <ul class="ub-dropdown__menu @if ($align === 'start') ub-dropdown__menu--start @endif" id="{{ $id }}-menu" role="menu" aria-labelledby="{{ $id }}-btn" hidden>
        {{ $slot }}
    </ul>
</div>
