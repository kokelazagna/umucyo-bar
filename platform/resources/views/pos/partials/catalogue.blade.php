{{-- Product picker shared by the POS and the table tab (resources/js/lib/catalogue.js). --}}
<section class="ub-pos__catalogue" data-pos-first aria-labelledby="pos-products-title">
    <h2 id="pos-products-title" class="ub-visually-hidden">Products</h2>
    <form role="search" class="ub-search ub-search--lg" data-ub-search data-pos-search-form>
        <label for="pos-q" class="ub-visually-hidden">Search products by name, code, brand or barcode</label>
        <x-ui.icon name="search" size="sm" class="ub-search__icon" />
        <input type="search" id="pos-q" name="q" placeholder="Search name, code or scan a barcode…" class="ub-input" autocomplete="off" enterkeyhint="search" data-pos-search>
        <x-ui.button variant="tertiary" size="sm" icon="x" label="Clear search" class="ub-search__clear" data-ub-search-clear hidden />
    </form>
    <div class="ub-chips" role="group" aria-label="Categories" data-pos-categories></div>
    <p class="ub-muted ub-pos__count" data-pos-count></p>
    <p class="ub-visually-hidden" aria-live="polite" data-pos-live></p>
    <div class="ub-pos__tiles" data-pos-tiles aria-busy="true">
        @for ($i = 0; $i < 8; $i++)<span class="ub-skeleton ub-skeleton--tile" aria-hidden="true"></span>@endfor
    </div>
    <x-ui.button :block="true" data-pos-more hidden>Show more</x-ui.button>
    <x-ui.empty-state title="No products match" text="Try another name, code or category." variant="no-results" data-pos-no-results hidden />
    <x-ui.empty-state title="No products to sell yet" text="Products with a selling unit appear here once they are added in Products." data-pos-no-products hidden />
    <x-ui.error-state title="Products could not be loaded" text="Check the connection, then try again." data-pos-load-error hidden>
        <x-slot:actions><x-ui.button icon="refresh-cw" data-pos-refresh>Try again</x-ui.button></x-slot:actions>
    </x-ui.error-state>
</section>
