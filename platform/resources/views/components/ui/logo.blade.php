@props(['variant' => 'color', 'markOnly' => false, 'label' => 'Umucyo Bar'])
{{-- The three-arc mark (BRAND_GUIDELINES §4): full colour, mono (white) or ink. One source for every use. --}}
<span {{ $attributes->class(['ub-logo', 'ub-logo--'.$variant => $variant !== 'color']) }}>
    <svg class="ub-logo__mark" viewBox="0 0 36 36" @if ($markOnly) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>
        <circle cx="18" cy="18" r="12" fill="none" stroke="#ffb347" stroke-width="8" stroke-dasharray="45 75.4" transform="rotate(100 18 18)"/>
        <circle cx="18" cy="18" r="12" fill="none" stroke="#ff9a3c" stroke-width="8" stroke-dasharray="17 75.4" stroke-dashoffset="-45" transform="rotate(100 18 18)"/>
        <circle cx="18" cy="18" r="12" fill="none" stroke="#f2706b" stroke-width="8" stroke-dasharray="11 75.4" stroke-dashoffset="-62" transform="rotate(100 18 18)"/>
    </svg>
    @unless ($markOnly)<span class="ub-logo__word">{{ $label }}</span>@endunless
</span>
