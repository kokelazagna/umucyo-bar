{{-- Sections of the inventory (F4b): links styled as tabs; each section is its own page and URL. --}}
<nav class="ub-tabs__list ub-subnav" aria-label="Inventory sections">
    @foreach (['web.inventory.index' => 'Stock', 'web.inventory.movements' => 'Movements', 'web.inventory.adjustments' => 'Adjustments'] as $route => $text)
        <a class="ub-tabs__tab" href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $text }}</a>
    @endforeach
</nav>
