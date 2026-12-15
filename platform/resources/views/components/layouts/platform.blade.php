@props(['title'])
{{--
    F6b platform shell (2026-12-10): the SUPER_ADMIN console, on the `platform` guard (P-017). It has no
    organization context and never shows the tenant navigation; every read and write still goes through
    /api/v1/platform/*, which authorizes the platform guard again.
--}}
<x-layouts.base :title="$title">
    @isset($head)
        <x-slot:head>{{ $head }}</x-slot:head>
    @endisset
    <div class="ub-shell" data-ub-shell data-sidebar="expanded">
        <aside class="ub-sidebar" id="ub-sidebar" aria-label="Sidebar">
            <div class="ub-sidebar__head">
                <span class="ub-sidebar__brand"><x-ui.logo /></span>
            </div>
            <nav class="ub-sidebar__nav" aria-label="Platform">
                <x-ui.nav-group label="Platform">
                    <x-ui.nav-link href="{{ route('web.platform.overview') }}" icon="layout-dashboard" :current="request()->routeIs('web.platform.overview')">Overview</x-ui.nav-link>
                    <x-ui.nav-link href="{{ route('web.platform.organizations') }}" icon="building-2" :current="request()->routeIs('web.platform.organizations*')">Organizations</x-ui.nav-link>
                    <x-ui.nav-link href="{{ route('web.platform.plans') }}" icon="receipt" :current="request()->routeIs('web.platform.plans')">Plans</x-ui.nav-link>
                    <x-ui.nav-link href="{{ route('web.platform.billing') }}" icon="receipt" :current="request()->routeIs('web.platform.billing*')">Billing</x-ui.nav-link>
                    <x-ui.nav-link href="{{ route('web.platform.reports') }}" icon="chart-column" :current="request()->routeIs('web.platform.reports')">Reports</x-ui.nav-link>
                </x-ui.nav-group>
                <x-ui.nav-group label="Administration">
                    <x-ui.nav-link href="{{ route('web.platform.admins') }}" icon="user-cog" :current="request()->routeIs('web.platform.admins')">Platform admins</x-ui.nav-link>
                    <x-ui.nav-link href="{{ route('web.platform.audit') }}" icon="scroll-text" :current="request()->routeIs('web.platform.audit')">Audit log</x-ui.nav-link>
                </x-ui.nav-group>
            </nav>
            <div class="ub-sidebar__foot">
                <x-ui.button variant="tertiary" icon="panel-left-close" label="Collapse sidebar" class="ub-sidebar__collapse" data-ub-sidebar-toggle aria-controls="ub-sidebar" aria-expanded="true" />
            </div>
        </aside>
        <div class="ub-backdrop" data-ub-nav-close aria-hidden="true"></div>
        <header class="ub-topbar">
            <x-ui.button variant="tertiary" icon="menu" label="Open menu" class="ub-topbar__menu-btn" data-ub-nav-toggle aria-controls="ub-sidebar" aria-expanded="false" />
            <p class="ub-topbar__title">{{ $title }}</p>
            <div class="ub-topbar__actions">
                <span class="ub-badge ub-badge--info">Platform</span>
                <span class="ub-muted ub-hide-narrow" data-platform-admin>{{ auth('platform')->user()?->full_name }}</span>
                <form data-ub-api="POST platform/auth/logout" data-ub-success="redirect" data-ub-redirect="{{ route('web.platform.login') }}">
                    <x-ui.button type="submit" icon="log-out">Sign out</x-ui.button>
                </form>
            </div>
        </header>
        <main id="main" class="ub-main" tabindex="-1">
            <div @class(['ub-container', 'ub-container--wide' => true])>{{ $slot }}</div>
        </main>
    </div>
    {{-- An expired platform session offers the platform sign-in, never the tenant one. --}}
    <x-ui.session-dialog :login="route('web.platform.login')" />
</x-layouts.base>
