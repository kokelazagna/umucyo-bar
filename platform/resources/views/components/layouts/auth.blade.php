@props(['title', 'wide' => false])
{{-- Sign-in, password reset and other pages without the shell. --}}
<x-layouts.base :title="$title">
    @isset($head)
        <x-slot:head>{{ $head }}</x-slot:head>
    @endisset
    <main id="main" class="ub-auth" tabindex="-1">
        <div @class(['ub-auth__card', 'ub-auth__card--wide' => $wide])>
            <div class="ub-auth__brand"><x-ui.logo :endorsed="true" /></div>
            {{ $slot }}
        </div>
        <p class="ub-auth__foot">{{ config('product.tagline') }}</p>
        <nav class="ub-auth__legal" aria-label="Legal">@include('landing._legal-links')</nav>
    </main>
</x-layouts.base>
