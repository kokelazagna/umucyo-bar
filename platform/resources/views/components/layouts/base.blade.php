@props(['title' => null, 'theme' => 'system', 'serverTheme' => null, 'bodyClass' => null, 'fixedTheme' => false, 'titleSuffix' => null])
@php($titleSuffix = $titleSuffix ?: config('product.name')) {{-- the bar's name on the bar's own documents (D-142) --}}
{{--
    Document shell for every page. The inline script runs before the first paint, so there is no theme flash:
    signed in: the saved preference ($serverTheme, /auth/preferences) wins and refreshes the local cache;
    otherwise the stored choice (localStorage "ub-theme") → $theme → prefers-color-scheme.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-title-suffix="{{ $titleSuffix }}" data-theme="light" data-theme-pref="{{ $theme }}" @if ($fixedTheme) data-theme-fixed @endif @if ($serverTheme) data-theme-server="{{ $serverTheme }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#6a4ae6">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ $titleSuffix }}</title>
    <meta name="application-name" content="{{ config('product.name') }}">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/brand/servegrid-mark.svg" type="image/svg+xml">
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var root = document.documentElement, server = root.getAttribute('data-theme-server'), pref = root.getAttribute('data-theme-pref') || 'system';
            if (root.hasAttribute('data-theme-fixed')) { root.setAttribute('data-theme', pref); return; } // print pages: always this theme
            try {
                if (server) { localStorage.setItem('ub-theme', server); pref = server; } else { pref = localStorage.getItem('ub-theme') || pref; }
            } catch (e) { pref = server || pref; }
            var dark = pref === 'dark' || (pref !== 'light' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
            root.setAttribute('data-theme', dark ? 'dark' : 'light');
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body @if ($bodyClass) class="{{ $bodyClass }}" @endif>
    <a class="ub-skip-link" href="#main">Skip to main content</a>
    <x-ui.icon-sprite />
    {{ $slot }}
    <ol class="ub-toast-region" id="ub-toasts" aria-live="polite" aria-label="Notifications">{{ $toasts ?? '' }}</ol>
    {{ $offline ?? '' }}
</body>
</html>
