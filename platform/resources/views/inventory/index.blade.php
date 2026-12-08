{{--
    F4b inventory: stock levels (legacy stock/index). Rows from GET products (search, low stock), with
    the stock in the base unit and its minimum; "Adjust" opens the adjustment dialog for that product.
--}}
<x-layouts.app title="Inventory">
    <x-slot:head>@vite('resources/js/pages/inventory.js')</x-slot:head>

    <x-ui.page-header title="Inventory" description="Stock in base units, every movement with its balance, and manual adjustments.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="stock-adjust" data-adjust-new>New adjustment</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-inventory="stock">
        @include('inventory.partials.subnav')
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter stock">
            <div class="ub-field ub-filter-bar__search">
                <label for="stock-q" class="ub-field__label">Search</label>
                <input type="search" id="stock-q" name="q" class="ub-input" autocomplete="off" placeholder="Name, brand, barcode or code">
            </div>
            <x-ui.select name="status" id="stock-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive']" />
            <x-ui.switch name="low" id="stock-low" label="Low stock only" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'stock'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Stock levels" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Product</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Code</x-ui.th>
                    <x-ui.th :numeric="true">In stock</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Minimum</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Selling units</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-medium">Average cost</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="7"><x-ui.skeleton :lines="4" label="Loading stock" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No products found', 'No product matches these filters.'], 'error' => 'Stock'])
            @include('partials.list-pager', ['label' => 'Stock pages'])
        </x-ui.card>
    </div>

    <template id="stock-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="meta"></span></td>
            <td class="ub-hide-narrow ub-num ub-nowrap" data-field="code"></td>
            <td class="ub-num"><span data-field="stock"></span><span class="ub-cell-sub" data-slot="state"></span></td>
            <td class="ub-num ub-hide-narrow" data-field="min"></td>
            <td class="ub-hide-medium" data-field="units"></td>
            <td class="ub-num ub-hide-medium" data-field="avg"></td>
            <td class="ub-table__actions">
                <div class="ub-row-actions">
                    <x-ui.button size="sm" variant="tertiary" icon="eye" label="View movements" href="#" class="ub-row-action" data-row-view />
                    <x-ui.button size="sm" variant="tertiary" icon="arrow-up-down" label="Adjust stock" class="ub-row-action" data-adjust-row data-ub-open="stock-adjust" />
                </div>
            </td>
        </tr>
    </template>

    @include('inventory.partials.adjust-dialog')
</x-layouts.app>
