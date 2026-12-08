@props([
    'variant' => 'secondary',  // primary, secondary, tertiary, danger, danger-outline
    'size' => 'md',            // sm, md, lg, xl
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'iconRight' => null,
    'label' => null,           // accessible name of an icon-only button (also its tooltip)
    'loading' => false,
    'disabled' => false,
    'block' => false,
])
@php
    $iconOnly = $label !== null && $slot->isEmpty();
    $classes = ['ub-btn', 'ub-btn--'.$variant, 'ub-btn--'.$size => $size !== 'md', 'ub-btn--icon' => $iconOnly, 'ub-btn--block' => $block];
    $iconSize = $size === 'sm' ? 'sm' : 'md';
@endphp
@if ($href && ! $disabled)
    <a href="{{ $href }}" {{ $attributes->class($classes) }} @if ($iconOnly) aria-label="{{ $label }}" title="{{ $label }}" @endif>
        @if ($icon)<x-ui.icon :name="$icon" :size="$iconSize" />@endif
        @unless ($iconOnly)<span>{{ $slot }}</span>@endunless
        @if ($iconRight)<x-ui.icon :name="$iconRight" :size="$iconSize" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}
        @if ($iconOnly) aria-label="{{ $label }}" title="{{ $label }}" @endif
        @if ($disabled || $loading) disabled @endif
        @if ($loading) aria-busy="true" @endif>
        @if ($icon)<x-ui.icon :name="$icon" :size="$iconSize" />@endif
        @unless ($iconOnly)<span>{{ $slot }}</span>@endunless
        @if ($iconRight)<x-ui.icon :name="$iconRight" :size="$iconSize" />@endif
        @if ($loading)<x-ui.spinner size="sm" class="ub-btn__spinner" label="Working" />@endif
    </button>
@endif
