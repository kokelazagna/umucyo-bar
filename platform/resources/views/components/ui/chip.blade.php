@props(['pressed' => false, 'count' => null])
{{-- Toggle chip (category or quick filter). State is aria-pressed, not colour alone. --}}
<button type="button" {{ $attributes->class('ub-chip') }} aria-pressed="{{ $pressed ? 'true' : 'false' }}">
    <span>{{ $slot }}</span>@if ($count !== null)<span class="ub-chip__count ub-num">{{ $count }}</span>@endif
</button>
