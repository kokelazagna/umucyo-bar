@props(['href' => null, 'icon' => null, 'danger' => false, 'separator' => false, 'checked' => null])
{{-- checked true/false makes it a menuitemradio (e.g. the theme choice). --}}
@php($role = $checked === null ? 'menuitem' : 'menuitemradio')
@if ($separator)
    <li role="separator" class="ub-dropdown__sep"></li>
@else
    <li role="none">
        @if ($href)
            <a href="{{ $href }}" role="{{ $role }}" @if ($checked !== null) aria-checked="{{ $checked ? 'true' : 'false' }}" @endif tabindex="-1" {{ $attributes->class(['ub-dropdown__item', 'ub-dropdown__item--danger' => $danger]) }}>@if ($icon)<x-ui.icon :name="$icon" size="sm" />@endif<span>{{ $slot }}</span></a>
        @else
            <button type="button" role="{{ $role }}" @if ($checked !== null) aria-checked="{{ $checked ? 'true' : 'false' }}" @endif tabindex="-1" {{ $attributes->class(['ub-dropdown__item', 'ub-dropdown__item--danger' => $danger]) }}>@if ($icon)<x-ui.icon :name="$icon" size="sm" />@endif<span>{{ $slot }}</span></button>
        @endif
    </li>
@endif
