@props(['text', 'id' => null])
{{-- Supplementary text only, never essential information. tooltip.js links it with aria-describedby; Esc hides it. --}}
@php($id ??= 'tip-'.\Illuminate\Support\Str::random(6))
<span {{ $attributes->class('ub-tooltip') }} data-ub-tooltip="{{ $id }}">
    {{ $slot }}
    <span class="ub-tooltip__bubble" role="tooltip" id="{{ $id }}">{{ $text }}</span>
</span>
