@props(['name', 'price', 'stock' => null, 'unit' => null, 'low' => false, 'category' => null])
{{-- POS catalogue tile: large touch target, name first, price in tabular figures. Out of stock = disabled with a text badge. --}}
@php($out = $stock !== null && $stock <= 0)
<button type="button" {{ $attributes->class(['ub-product-tile', 'ub-product-tile--out' => $out]) }} @disabled($out)>
    <span class="ub-product-tile__name">{{ $name }}</span>
    @if ($category)<span class="ub-product-tile__meta">{{ $category }}</span>@endif
    <span class="ub-product-tile__foot">
        <span class="ub-product-tile__price ub-num">@money($price)</span>
        @if ($out)
            <x-ui.badge variant="danger">Out of stock</x-ui.badge>
        @elseif ($low)
            <x-ui.badge variant="warning"><span class="ub-num">{{ $stock }}</span>&nbsp;left</x-ui.badge>
        @elseif ($stock !== null)
            <span class="ub-product-tile__meta ub-num">{{ $stock }} {{ $unit }}</span>
        @endif
    </span>
</button>
