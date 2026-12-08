@props(['time' => null, 'datetime' => null, 'meta' => null])
<li {{ $attributes->class('ub-timeline__item') }}>
    <div>{{ $slot }}</div>
    <p class="ub-timeline__meta">@if ($time)<time @if ($datetime) datetime="{{ $datetime }}" @endif>{{ $time }}</time>@endif @if ($time && $meta) · @endif {{ $meta }}</p>
</li>
