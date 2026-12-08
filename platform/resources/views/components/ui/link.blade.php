@props(['href'])
{{-- Navigation only. A state change is always a <button> in a form with CSRF. --}}
<a href="{{ $href }}" {{ $attributes->class('ub-link') }}>{{ $slot }}</a>
