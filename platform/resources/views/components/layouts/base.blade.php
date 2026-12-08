@props(['title' => null, 'theme' => 'system', 'bodyClass' => null])
{{--
    Document shell for every page. The inline script runs before the first paint, so there is no theme flash:
    stored choice (localStorage "ub-theme") → server preference ($theme, from /auth/preferences later) → prefers-color-scheme.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light" data-theme-pref="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#6a4ae6">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'Umucyo Bar') }}</title>
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var root = document.documentElement, pref = root.getAttribute('data-theme-pref') || 'system';
            try { pref = localStorage.getItem('ub-theme') || pref; } catch (e) {}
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
