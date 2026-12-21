{{-- Privacy notice and terms of service: the text comes from resources/legal, escaped by LegalText. --}}
<x-layouts.base :title="$text['title']" theme="light" body-class="lp">
    <x-slot:head>
        <meta name="description" content="{{ $text['title'] }} of ServeGrid.">
        <link rel="canonical" href="{{ route('legal', $text['name']) }}">
        @if ($text['open'])<meta name="robots" content="noindex">@endif
        @vite('resources/css/landing.css')
    </x-slot:head>

    <header class="lp-top">
        <div class="lp-wrap lp-top__in">
            <a class="lp-top__logo" href="{{ route('home') }}" aria-label="ServeGrid"><x-ui.logo /></a>
            <div class="lp-top__go">
                <x-ui.theme-menu />
                @guest('web')<a class="lp-top__sign-in" href="{{ route('login') }}">Sign in</a>@endguest
            </div>
        </div>
    </header>

    <main id="main" class="lp-wrap lp-legal" tabindex="-1">
        <h1>{{ $text['title'] }}</h1>
        @if ($text['open'])
            <p class="lp-todo">Draft with {{ $text['open'] }} open points, marked in the text. It is shown only on this computer until they are filled in.</p>
        @endif
        <div class="lp-legal__body">
            <nav class="lp-legal__nav" aria-label="On this page">
                <ul>@foreach ($text['sections'] as $id => $section)<li><a href="#{{ $id }}">{{ $section }}</a></li>@endforeach</ul>
            </nav>
            <article class="lp-legal__text">{!! $text['html'] !!}</article>
        </div>
    </main>

    <footer class="lp-foot">
        <div class="lp-wrap lp-foot__in">
            <div><x-ui.logo :endorsed="true" /><p>{{ config('product.category') }}, made in Rwanda.</p></div>
            <nav aria-label="Footer">@include('landing._legal-links')</nav>
        </div>
    </footer>
</x-layouts.base>
