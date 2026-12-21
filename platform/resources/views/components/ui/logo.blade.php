@props(['variant' => 'color', 'markOnly' => false, 'endorsed' => false, 'label' => config('product.name')])
{{-- The ServeGrid mark (BRAND_GUIDELINES §4, D-142): an S of two grid pieces around one round table. Colour, mono (white)
     or ink. Always the software, never the bar: a bar's name is plain text from its own record. --}}
<span {{ $attributes->class(['ub-logo', 'ub-logo--'.$variant => $variant !== 'color']) }}>
    <svg class="ub-logo__mark" viewBox="0 0 36 36" @if ($markOnly) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>
        <path d="M12 3h19a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H14.5a2.5 2.5 0 0 0-2.5 2.5v2H5a2 2 0 0 1-2-2V12a9 9 0 0 1 9-9Z"/>
        <path d="M24 33H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16.5a2.5 2.5 0 0 0 2.5-2.5v-2h7a2 2 0 0 1 2 2V24a9 9 0 0 1-9 9Z"/>
        <circle cx="18" cy="18" r="4.25"/>
    </svg>
    @unless ($markOnly)<span class="ub-logo__word">{{ $label }}@if ($endorsed)<span class="ub-logo__by">{{ config('product.endorsement') }}</span>@endif</span>@endunless
</span>
