@props(['name', 'size' => 'md', 'label' => null])
{{-- Decorative unless a label is given (then role="img" with that name). --}}
<svg {{ $attributes->class(['ub-icon', 'ub-icon--'.$size => $size !== 'md']) }}
    @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif><use href="#i-{{ $name }}"/></svg>
