{{-- Shared body of the HTML error pages. Never shows technical details. --}}
@props(['code', 'title', 'text', 'icon' => 'triangle-alert', 'action' => 'home'])
<div class="ub-state ub-state--{{ $code >= 500 || $code === 403 ? 'error' : 'forbidden' }}">
    <span class="ub-state__icon"><x-ui.icon :name="$icon" size="lg" /></span>
    <p class="ub-state__ref">Error {{ $code }}</p>
    <h1 class="ub-state__title">{{ $title }}</h1>
    <p class="ub-state__text">{{ $text }}</p>
    <div class="ub-state__actions">
        @if ($action === 'login')
            <x-ui.button variant="primary" href="{{ route('login') }}">Sign in</x-ui.button>
        @elseif ($action === 'retry')
            <x-ui.button variant="primary" href="{{ url()->current() }}" icon="refresh-cw">Try again</x-ui.button>
            <x-ui.button href="{{ url('/') }}">Go to home</x-ui.button>
        @else
            <x-ui.button variant="primary" href="{{ url('/') }}">Go to home</x-ui.button>
        @endif
        @if ($code === 403 && auth()->check())
            {{-- A suspended organization would send "Go to home" straight back here: always offer a way out. --}}
            <x-ui.button icon="log-out" data-ub-logout>Sign out</x-ui.button>
        @endif
    </div>
</div>
