@props(['value' => 0, 'max' => 100, 'label', 'variant' => 'primary'])
{{-- Proportion bar (share of a total, stock level). The number is always printed next to it by the caller. --}}
@php($pct = $max > 0 ? max(0, min(100, $value / $max * 100)) : 0)
<svg {{ $attributes->class(['ub-meter', 'ub-meter--'.$variant]) }} viewBox="0 0 100 6" preserveAspectRatio="none" role="img" aria-label="{{ $label }}: {{ round($pct) }}%">
    <rect class="ub-meter__track" width="100" height="6" rx="3"/>
    <rect class="ub-meter__fill" width="{{ round($pct, 2) }}" height="6" rx="3"/>
</svg>
