@props(['label', 'value' => null, 'unit' => null, 'trend' => null, 'trendLabel' => null, 'loading' => false])
{{-- One real metric from a report service. trend: up, down or flat, always with a text label (never colour alone). --}}
<div {{ $attributes->class(['ub-card', 'ub-stat']) }} @if ($loading) aria-busy="true" @endif>
    <p class="ub-stat__label">{{ $label }}</p>
    @if ($loading)
        <span class="ub-skeleton ub-skeleton--value"></span><span class="ub-visually-hidden">Loading</span>
    @else
        <p class="ub-stat__value ub-num">{{ $value }}@if ($unit) <span class="ub-stat__unit">{{ $unit }}</span>@endif</p>
        @if ($trend)
            <p class="ub-stat__trend ub-stat__trend--{{ $trend }}">
                <x-ui.icon :name="['up' => 'arrow-up', 'down' => 'arrow-down', 'flat' => 'arrow-up-down'][$trend]" size="sm" />
                <span>{{ $trendLabel }}</span>
            </p>
        @endif
    @endif
</div>
