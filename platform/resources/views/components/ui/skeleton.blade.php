@props(['lines' => 3, 'title' => false, 'label' => 'Loading'])
{{-- Placeholder with the final layout's shape (no layout shift). --}}
<div {{ $attributes->class('ub-stack') }} aria-busy="true">
    <span class="ub-visually-hidden" role="status">{{ $label }}</span>
    @if ($title)<span class="ub-skeleton ub-skeleton--title" aria-hidden="true"></span>@endif
    @for ($i = 0; $i < $lines; $i++)
        <span @class(['ub-skeleton', 'ub-skeleton--short' => $i === $lines - 1 && $lines > 1]) aria-hidden="true"></span>
    @endfor
</div>
