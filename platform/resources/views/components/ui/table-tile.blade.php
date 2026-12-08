@props(['name', 'status' => 'free', 'seats' => null, 'since' => null, 'total' => null, 'drafts' => 0, 'href' => '#'])
{{--
    Floor-plan tile for one table. status: free, open (an open tab) or drafts (rounds drafted, not served yet).
    The status is written in words; colour and the left rule only reinforce it.
--}}
@php
    [$text, $variant] = match ($status) {
        'open' => ['Open tab', 'primary'],
        'drafts' => ['Rounds to serve', 'warning'],
        default => ['Free', 'neutral'],
    };
@endphp
<a href="{{ $href }}" {{ $attributes->class(['ub-table-tile', 'ub-table-tile--'.$status]) }}>
    <span class="ub-table-tile__head">
        <span class="ub-table-tile__name">{{ $name }}</span>
        <x-ui.badge :variant="$variant" :dot="$status !== 'free'">{{ $text }}</x-ui.badge>
    </span>
    @if ($status === 'free')
        <span class="ub-table-tile__meta">@if ($seats){{ $seats }} seats @endif</span>
    @else
        <span class="ub-table-tile__total ub-num">@money($total)</span>
        <span class="ub-table-tile__meta">
            @if ($since)Since <span class="ub-num">{{ $since }}</span>@endif
            @if ($drafts) · <span class="ub-num">{{ $drafts }}</span> {{ \Illuminate\Support\Str::plural('draft', $drafts) }}@endif
        </span>
    @endif
</a>
