@props(['title', 'theme' => 'system'])
{{-- Authenticated shell: grouped collapsible sidebar (off-canvas below 1024 px), top bar, main. Slots: nav, actions. --}}
<x-layouts.base :title="$title" :theme="$theme">
    <div class="ub-shell" data-ub-shell data-sidebar="expanded">
        <aside class="ub-sidebar" id="ub-sidebar" aria-label="Sidebar">
            <div class="ub-sidebar__head"><x-ui.logo /></div>
            <nav class="ub-sidebar__nav" aria-label="Main">{{ $nav ?? '' }}</nav>
            <div class="ub-sidebar__foot">
                <x-ui.button variant="tertiary" icon="panel-left-close" label="Collapse sidebar" class="ub-sidebar__collapse" data-ub-sidebar-toggle aria-controls="ub-sidebar" aria-expanded="true" />
            </div>
        </aside>
        <div class="ub-backdrop" data-ub-nav-close aria-hidden="true"></div>
        <header class="ub-topbar">
            <x-ui.button variant="tertiary" icon="menu" label="Open menu" class="ub-topbar__menu-btn" data-ub-nav-toggle aria-controls="ub-sidebar" aria-expanded="false" />
            <p class="ub-topbar__title">{{ $title }}</p>
            <div class="ub-topbar__actions">
                {{ $actions ?? '' }}
                <x-ui.theme-menu />
            </div>
        </header>
        <main id="main" class="ub-main" tabindex="-1">
            <div class="ub-container">{{ $slot }}</div>
        </main>
    </div>
    @isset($offline)
        <x-slot:offline>{{ $offline }}</x-slot:offline>
    @endisset
    @isset($toasts)
        <x-slot:toasts>{{ $toasts }}</x-slot:toasts>
    @endisset
</x-layouts.base>
