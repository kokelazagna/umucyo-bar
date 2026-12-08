@props(['title', 'description' => null])
{{-- The single h1 of a page, with optional breadcrumbs and page actions. --}}
<header {{ $attributes->class('ub-page-header') }}>
    <div class="ub-page-header__text">
        {{ $breadcrumbs ?? '' }}
        <h1>{{ $title }}</h1>
        @if ($description)<p class="ub-page-header__desc">{{ $description }}</p>@endif
    </div>
    @isset($actions)<div class="ub-page-header__actions">{{ $actions }}</div>@endisset
</header>
