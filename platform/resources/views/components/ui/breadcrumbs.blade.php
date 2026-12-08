@props(['items' => []])
{{-- items: label => url; the last item is the current page (no link). --}}
<nav {{ $attributes->class('ub-breadcrumbs') }} aria-label="Breadcrumb">
    <ol>
        @foreach ($items as $label => $url)
            <li>
                @if ($loop->last)<span aria-current="page">{{ $label }}</span>@else<a href="{{ $url }}">{{ $label }}</a>@endif
            </li>
        @endforeach
    </ol>
</nav>
