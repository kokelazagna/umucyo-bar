{{--
    F4a products list (legacy products/index). Rows from GET products (search by name, brand, barcode
    or code; category; status; low stock), newest first, paginated. Stock is in the base unit.
    Filters live in the URL (resources/js/lib/list-page.js).
--}}
<x-layouts.app title="Products">
    <x-slot:head>@vite('resources/js/pages/products.js')</x-slot:head>

    <x-ui.page-header title="Products" description="What the bar sells, with its stock in base units, prices and selling units.">
        <x-slot:actions>
            <x-ui.button icon="boxes" href="{{ route('web.products.categories') }}">Categories</x-ui.button>
            <x-ui.button variant="primary" icon="plus" href="{{ route('web.products.create') }}">New product</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-products>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter products">
            <div class="ub-field ub-filter-bar__search">
                <label for="products-q" class="ub-field__label">Search</label>
                <input type="search" id="products-q" name="q" class="ub-input" autocomplete="off" placeholder="Name, brand, barcode or code">
            </div>
            <x-ui.select name="category" id="products-category" label="Category" :options="['' => 'All categories']" data-products-categories />
            <x-ui.select name="status" id="products-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive']" />
            <x-ui.switch name="low" id="products-low" label="Low stock only" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'products'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        @include('partials.list-bulk', ['noun' => ['product', 'products']])
        <x-ui.card :flush="true">
            <x-ui.table caption="Products" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th class="ub-table__select"><label class="ub-check"><input type="checkbox" data-list-select-all aria-label="Select all products on this page" disabled></label></x-ui.th>
                    <x-ui.th>Product</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Code</x-ui.th>
                    <x-ui.th class="ub-hide-narrow ub-hide-medium">Barcode</x-ui.th>
                    <x-ui.th class="ub-hide-wide">Category</x-ui.th>
                    <x-ui.th :numeric="true">In stock</x-ui.th>
                    <x-ui.th :numeric="true">Selling price</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-wide">Purchase price</x-ui.th>
                    <x-ui.th class="ub-hide-wide">Selling units</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="11"><x-ui.skeleton :lines="4" label="Loading products" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No products found', 'No product matches these filters. New products are added with “New product”.'], 'error' => 'Products'])
            @include('partials.list-pager', ['label' => 'Products pages'])
        </x-ui.card>
    </div>

    <template id="products-row">
        <tr>
            <td class="ub-cell-main">
                <a class="ub-link" data-field="name"></a>
                <span class="ub-muted ub-cell-sub" data-field="meta"></span>
                <span class="ub-muted ub-cell-sub ub-only-narrow" data-field="codes"></span>
                <span class="ub-muted ub-cell-sub ub-only-medium" data-field="barcode-sub"></span>
            </td>
            <td class="ub-hide-narrow ub-num ub-nowrap" data-field="code"></td>
            <td class="ub-hide-narrow ub-hide-medium ub-num ub-nowrap" data-field="barcode"></td>
            <td class="ub-hide-wide" data-field="category"></td>
            <td class="ub-num"><span data-field="stock"></span><span class="ub-cell-sub" data-slot="stock-state"></span></td>
            <td class="ub-num" data-field="selling"></td>
            <td class="ub-num ub-hide-wide" data-field="purchase"></td>
            <td class="ub-hide-wide" data-field="units"></td>
            <td data-slot="status"></td>
            @include('partials.row-actions', ['viewButton' => true])
        </tr>
    </template>

    <x-ui.drawer id="product-view" title="Product" data-product-view>
        <dl class="ub-kv" data-product-view-list></dl>
        <x-slot:footer>
            <x-ui.button data-ub-close>Close</x-ui.button>
            <x-ui.button variant="primary" icon="pencil" href="#" data-product-view-edit>Edit product</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</x-layouts.app>
