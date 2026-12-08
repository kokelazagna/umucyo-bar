@props(['current' => 1, 'last' => 1, 'total' => 0, 'perPage' => 25, 'label' => 'results'])
{{-- Server-side pagination. Links keep the current query string. --}}
@php
    $from = $total ? ($current - 1) * $perPage + 1 : 0;
    $to = min($total, $current * $perPage);
    $pages = collect([1, $current - 1, $current, $current + 1, $last])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
    $url = fn (int $page) => request()->fullUrlWithQuery(['page' => $page]);
@endphp
<nav {{ $attributes->class('ub-pagination') }} aria-label="Pagination">
    <p class="ub-pagination__summary">Showing <span class="ub-num">{{ number_format($from) }}–{{ number_format($to) }}</span> of <span class="ub-num">{{ number_format($total) }}</span> {{ $label }}</p>
    <ul class="ub-pagination__pages">
        <li><x-ui.button size="sm" variant="tertiary" icon="chevron-left" label="Previous page" :href="$current > 1 ? $url($current - 1) : null" :disabled="$current <= 1" /></li>
        @foreach ($pages as $i => $page)
            @if ($i > 0 && $page - $pages[$i - 1] > 1)<li aria-hidden="true" class="ub-muted">…</li>@endif
            <li>
                <a href="{{ $url($page) }}" class="ub-btn ub-btn--tertiary ub-btn--sm ub-pagination__page ub-num" aria-label="Page {{ $page }}" @if ($page === $current) aria-current="page" @endif>{{ $page }}</a>
            </li>
        @endforeach
        <li><x-ui.button size="sm" variant="tertiary" icon="chevron-right" label="Next page" :href="$current < $last ? $url($current + 1) : null" :disabled="$current >= $last" /></li>
    </ul>
</nav>
