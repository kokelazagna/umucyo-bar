@props(['title', 'text' => null, 'variant' => 'empty'])
{{-- variant "empty": nothing exists yet (offer the first action). "no-results": filters matched nothing (offer to clear them). --}}
<div {{ $attributes->class('ub-state') }}>
    <span class="ub-state__icon"><x-ui.icon :name="$variant === 'no-results' ? 'search-x' : 'inbox'" size="lg" /></span>
    <h2 class="ub-state__title">{{ $title }}</h2>
    @if ($text)<p class="ub-state__text">{{ $text }}</p>@endif
    @isset($actions)<div class="ub-state__actions">{{ $actions }}</div>@endisset
</div>
