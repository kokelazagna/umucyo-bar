@props(['title', 'text' => null])
<div {{ $attributes->class(['ub-state', 'ub-state--success']) }} role="status">
    <span class="ub-state__icon"><x-ui.icon name="circle-check" size="lg" /></span>
    <h2 class="ub-state__title">{{ $title }}</h2>
    @if ($text)<p class="ub-state__text">{{ $text }}</p>@endif
    @isset($actions)<div class="ub-state__actions">{{ $actions }}</div>@endisset
</div>
