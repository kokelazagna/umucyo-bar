@props(['variant' => 'info', 'title' => null, 'live' => false])
{{-- Inline message. live = announced at once (role="alert" for danger, "status" otherwise). --}}
@php($icon = ['info' => 'info', 'success' => 'circle-check', 'warning' => 'triangle-alert', 'danger' => 'circle-alert'][$variant])
<div {{ $attributes->class(['ub-alert', 'ub-alert--'.$variant]) }} @if ($live) role="{{ $variant === 'danger' ? 'alert' : 'status' }}" @endif>
    <x-ui.icon :name="$icon" class="ub-alert__icon" />
    <div class="ub-alert__body">
        @if ($title)<p class="ub-alert__title">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
