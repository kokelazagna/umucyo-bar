@props(['title'])
{{-- HTML error pages (F1): rendered without the shell, so they work even when no session or membership exists. --}}
<x-layouts.base :title="$title">
    <main id="main" class="ub-auth" tabindex="-1">
        <div class="ub-auth__card ub-auth__card--wide">
            <div class="ub-auth__brand"><x-ui.logo /></div>
            {{ $slot }}
        </div>
    </main>
</x-layouts.base>
