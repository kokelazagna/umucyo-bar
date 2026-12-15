@props(['title'])
{{-- Sign-in, password reset and other pages without the shell. --}}
<x-layouts.base :title="$title">
    @isset($head)
        <x-slot:head>{{ $head }}</x-slot:head>
    @endisset
    <main id="main" class="ub-auth" tabindex="-1">
        <div class="ub-auth__card">
            <div class="ub-auth__brand"><x-ui.logo /></div>
            {{ $slot }}
        </div>
        <p class="ub-auth__foot">Umucyo Bar · Bar stock, sales and business management</p>
    </main>
</x-layouts.base>
