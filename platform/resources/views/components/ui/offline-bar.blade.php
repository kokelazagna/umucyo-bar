@props(['state' => 'online', 'pending' => 0, 'static' => false])
{{-- Connection and sync status (UX_STANDARDS §7). F0 renders the states; the offline module drives it from F7 on. --}}
@php
    [$icon, $text] = match ($state) {
        'offline' => ['wifi-off', 'You are offline. Sales are saved on this device.'],
        'syncing' => ['refresh-cw', 'Syncing saved actions…'],
        'attention' => ['triangle-alert', 'Some saved actions could not be synced.'],
        default => ['wifi', 'Back online. Everything is synced.'],
    };
@endphp
<div {{ $attributes->class(['ub-offline-bar', 'ub-offline-bar--'.$state, 'ub-offline-bar--static' => $static]) }} role="status" data-ub-offline-bar>
    <span class="ub-offline-bar__status"><x-ui.icon :name="$icon" size="sm" /> <span>{{ $text }}</span></span>
    @if ($pending > 0)<span><span class="ub-num">{{ $pending }}</span> {{ \Illuminate\Support\Str::plural('action', $pending) }} waiting</span>@endif
    {{ $slot }}
</div>
