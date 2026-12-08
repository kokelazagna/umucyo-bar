@props(['variant' => 'info', 'title' => null])
{{-- A server-rendered toast (e.g. a flash message). toast.js creates the same markup; errors do not auto-dismiss. --}}
@php($icon = ['info' => 'info', 'success' => 'circle-check', 'warning' => 'triangle-alert', 'danger' => 'circle-alert'][$variant])
<li {{ $attributes->class(['ub-toast', 'ub-toast--'.$variant => $variant !== 'info']) }} @if ($variant === 'danger') role="alert" @endif data-ub-toast @if ($variant !== 'danger') data-timeout="5000" @endif>
    <x-ui.icon :name="$icon" />
    <div class="ub-toast__body">
        @if ($title)<p class="ub-alert__title">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
    <x-ui.button variant="tertiary" size="sm" icon="x" label="Dismiss" data-ub-toast-close />
</li>
