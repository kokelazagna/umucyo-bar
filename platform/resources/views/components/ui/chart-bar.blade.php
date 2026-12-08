@props(['data' => [], 'caption', 'format' => 'number', 'unit' => null, 'height' => 'md'])
{{--
    Bar chart for a short series (days, categories). Honest scale: bars start at zero (UX_STANDARDS charts).
    SVG geometry (no inline styles, CSP-safe); the exact values are in a visually hidden table for screen readers
    and in each bar's <title> for pointer users. Values come from report services only.
--}}
@php
    $values = array_map('floatval', array_values($data));
    $labels = array_keys($data);
    $count = max(count($values), 1);
    // A "nice" top of scale (1, 2, 2.5, 5 × 10^n) so the gridlines read as round figures.
    $peak = max($values ?: [0]) ?: 1;
    $magnitude = 10 ** floor(log10($peak));
    $max = $magnitude * collect([1, 2, 2.5, 5, 10])->first(fn ($step) => $step * $magnitude >= $peak);
    $axis = fn ($v) => \App\Support\View\Format::compact($v);
    $slot = 100 / $count;
    $gap = min(2.5, $slot * 0.25);
    $show = fn ($v) => $format === 'money' ? \App\Support\View\Format::money($v) : \App\Support\View\Format::number($v).($unit ? ' '.$unit : '');
@endphp
<figure {{ $attributes->class(['ub-chart', 'ub-chart--'.$height]) }}>
    <figcaption class="ub-visually-hidden">{{ $caption }}</figcaption>
    <div class="ub-chart__plot" aria-hidden="true">
        <span class="ub-chart__axis ub-chart__axis--max ub-num">{{ $axis($max) }}</span>
        <span class="ub-chart__axis ub-chart__axis--mid ub-num">{{ $axis($max / 2) }}</span>
        <svg class="ub-chart__svg" viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false">
            <line class="ub-chart__grid" x1="0" x2="100" y1="0.5" y2="0.5" vector-effect="non-scaling-stroke"/>
            <line class="ub-chart__grid" x1="0" x2="100" y1="50" y2="50" vector-effect="non-scaling-stroke"/>
            <line class="ub-chart__base" x1="0" x2="100" y1="99.5" y2="99.5" vector-effect="non-scaling-stroke"/>
            @foreach ($values as $i => $value)
                @php($h = $value / $max * 100)
                <rect class="ub-chart__bar" x="{{ round($i * $slot + $gap / 2, 3) }}" y="{{ round(100 - $h, 3) }}" width="{{ round($slot - $gap, 3) }}" height="{{ round($h, 3) }}"><title>{{ $labels[$i] }}: {{ $show($value) }}</title></rect>
            @endforeach
        </svg>
        <span class="ub-chart__axis ub-chart__axis--zero ub-num">0</span>
    </div>
    <ol class="ub-chart__labels" aria-hidden="true">
        @foreach ($labels as $label)<li>{{ $label }}</li>@endforeach
    </ol>
    <table class="ub-visually-hidden">
        <caption>{{ $caption }}</caption>
        <tbody>
            @foreach ($labels as $i => $label)<tr><th scope="row">{{ $label }}</th><td>{{ $show($values[$i]) }}</td></tr>@endforeach
        </tbody>
    </table>
</figure>
