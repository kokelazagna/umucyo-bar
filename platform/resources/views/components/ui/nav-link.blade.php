@props(['href' => null, 'icon', 'current' => false, 'phase' => null])
{{--
    Only links the role may open are rendered; the server still enforces access.
    Without href the module is not built yet (F1, D-063): a disabled entry with a "Soon" badge.
--}}
<li>
    @if ($href)
        <a href="{{ $href }}" {{ $attributes->class('ub-sidebar__link') }} @if ($current) aria-current="page" @endif title="{{ trim($slot) }}">
            <x-ui.icon :name="$icon" />
            <span class="ub-sidebar__label">{{ $slot }}</span>
        </a>
    @else
        <span {{ $attributes->class(['ub-sidebar__link', 'ub-sidebar__link--soon']) }} aria-disabled="true" title="{{ trim($slot) }}{{ $phase ? ' (arrives in '.$phase.')' : '' }}">
            <x-ui.icon :name="$icon" />
            <span class="ub-sidebar__label">{{ $slot }}</span>
            <span class="ub-sidebar__soon">Soon</span>
        </span>
    @endif
</li>
