@props(['title' => 'You don’t have access to this page', 'text' => 'Ask the owner of your organization if you need it.'])
<div {{ $attributes->class(['ub-state', 'ub-state--forbidden']) }}>
    <span class="ub-state__icon"><x-ui.icon name="shield-x" size="lg" /></span>
    <h2 class="ub-state__title">{{ $title }}</h2>
    <p class="ub-state__text">{{ $text }}</p>
    @isset($actions)<div class="ub-state__actions">{{ $actions }}</div>@endisset
</div>
