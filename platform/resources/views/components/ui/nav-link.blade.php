@props(['href', 'icon', 'current' => false])
{{-- Only links the role may open are rendered; the server still enforces access. --}}
<li>
    <a href="{{ $href }}" {{ $attributes->class('ub-sidebar__link') }} @if ($current) aria-current="page" @endif title="{{ trim($slot) }}">
        <x-ui.icon :name="$icon" />
        <span class="ub-sidebar__label">{{ $slot }}</span>
    </a>
</li>
