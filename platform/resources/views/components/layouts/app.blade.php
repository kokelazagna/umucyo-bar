@props(['title', 'theme' => 'system', 'wide' => false])
{{--
    Authenticated shell: grouped collapsible sidebar (off-canvas below 1024 px), top bar, main.
    $shell (view composer, App\Support\View\Shell) carries the signed-in member's user, organization,
    role, memberships, theme and role-filtered navigation. Without it (galleries) the slots are used.
--}}
@php($shell ??= null)
<x-layouts.base :title="$title" :theme="$theme" :server-theme="$shell['theme'] ?? null">
    <x-slot:head>
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/icons/icon-192.png">
        {{ $head ?? '' }}
    </x-slot:head>
    <div class="ub-shell" data-ub-shell data-sidebar="expanded">
        <aside class="ub-sidebar" id="ub-sidebar" aria-label="Sidebar">
            <div class="ub-sidebar__head">
                @if ($shell)<a href="{{ route('home') }}" class="ub-sidebar__brand" aria-label="{{ config('product.name') }} home"><x-ui.logo /></a>@else<x-ui.logo />@endif
            </div>
            <nav class="ub-sidebar__nav" aria-label="Main">
                @isset($nav)
                    {{ $nav }}
                @else
                    @foreach ($shell['nav'] ?? [] as $group)
                        <x-ui.nav-group :label="$group['label']">
                            @foreach ($group['items'] as $item)
                                <x-ui.nav-link :href="$item['href']" :icon="$item['icon']" :current="$item['current']" :phase="$item['phase']">{{ $item['label'] }}</x-ui.nav-link>
                            @endforeach
                        </x-ui.nav-group>
                    @endforeach
                @endisset
            </nav>
            <div class="ub-sidebar__foot">
                <x-ui.button variant="tertiary" icon="panel-left-close" label="Collapse sidebar" class="ub-sidebar__collapse" data-ub-sidebar-toggle aria-controls="ub-sidebar" aria-expanded="true" />
            </div>
        </aside>
        <div class="ub-backdrop" data-ub-nav-close aria-hidden="true"></div>
        <header class="ub-topbar">
            <x-ui.button variant="tertiary" icon="menu" label="Open menu" class="ub-topbar__menu-btn" data-ub-nav-toggle aria-controls="ub-sidebar" aria-expanded="false" />
            @if ($shell)
                <x-ui.org-switcher :organization="$shell['organization']" :memberships="$shell['memberships']" :membership-id="$shell['membership_id']" />
            @endif
            <p class="ub-topbar__title">{{ $title }}</p>
            <div class="ub-topbar__actions">
                {{ $actions ?? '' }}
                <x-ui.theme-menu />
                @if ($shell)<x-ui.user-menu :user="$shell['user']" :role="$shell['role']" />@endif
            </div>
        </header>
        <main id="main" class="ub-main" tabindex="-1">
            <div @class(['ub-container', 'ub-container--wide' => $wide])>{{ $slot }}</div>
        </main>
    </div>
    @if ($shell)<x-ui.session-dialog />@endif
    <x-slot:offline>{{ $offline ?? '' }}@if ($shell)<x-ui.offline-center :shell="$shell" />@endif</x-slot:offline>
    @isset($toasts)
        <x-slot:toasts>{{ $toasts }}</x-slot:toasts>
    @endisset
</x-layouts.base>
