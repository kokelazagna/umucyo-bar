@props(['count' => null])
{{-- List toolbar: search and filters on the left, view actions on the right, result count below. --}}
<div {{ $attributes->class('ub-filter-bar') }}>
    <div class="ub-filter-bar__filters">{{ $slot }}</div>
    @isset($actions)<div class="ub-filter-bar__actions">{{ $actions }}</div>@endisset
    @if ($count !== null)<p class="ub-filter-bar__count" role="status">{{ $count }}</p>@endif
</div>
