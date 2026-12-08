@props(['title' => 'Something went wrong', 'text' => 'Your data is safe. Try again in a moment.', 'reference' => null])
{{-- Never shows technical details; the reference lets support find the log entry. --}}
<div {{ $attributes->class(['ub-state', 'ub-state--error']) }} role="alert">
    <span class="ub-state__icon"><x-ui.icon name="triangle-alert" size="lg" /></span>
    <h2 class="ub-state__title">{{ $title }}</h2>
    <p class="ub-state__text">{{ $text }}</p>
    @if ($reference)<p class="ub-state__ref">Reference: <span class="ub-num">{{ $reference }}</span></p>@endif
    @isset($actions)<div class="ub-state__actions">{{ $actions }}</div>@endisset
</div>
