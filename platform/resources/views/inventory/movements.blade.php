{{--
    F4b stock movements (legacy stock movements). Rows from GET stock/movements (product, type, from,
    to), newest first: every stock change with the resulting balance, in base units.
--}}
<x-layouts.app title="Stock movements">
    <x-slot:head>@vite('resources/js/pages/inventory.js')</x-slot:head>

    <x-ui.page-header title="Inventory" description="Stock in base units, every movement with its balance, and manual adjustments.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="stock-adjust" data-adjust-new>New adjustment</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-inventory="movements">
        @include('inventory.partials.subnav')
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter movements">
            <div class="ub-field ub-filter-bar__search">
                <label for="movements-q" class="ub-field__label">Search</label>
                <input type="search" id="movements-q" name="q" class="ub-input" autocomplete="off" placeholder="Product, code or reason">
            </div>
            <x-ui.select name="product" id="movements-product" label="Product" :options="['' => 'All products']" data-inventory-products />
            <x-ui.select name="type" id="movements-type" label="Type" :options="['' => 'All types', 'purchase' => 'Purchase', 'purchase_cancel' => 'Purchase cancelled', 'sale' => 'Sale', 'sale_cancel' => 'Sale cancelled', 'damaged' => 'Damaged', 'expired' => 'Expired', 'missing' => 'Missing', 'returned' => 'Returned', 'correction' => 'Correction']" />
            <x-ui.input type="date" name="from" id="movements-from" label="From" />
            <x-ui.input type="date" name="to" id="movements-to" label="To" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'movements'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Stock movements" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Date</x-ui.th>
                    <x-ui.th>Product</x-ui.th>
                    <x-ui.th>Type</x-ui.th>
                    <x-ui.th :numeric="true">Change</x-ui.th>
                    <x-ui.th :numeric="true">Balance</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Reference</x-ui.th>
                    <x-ui.th class="ub-hide-medium">By</x-ui.th>
                </x-slot:head>
                <tr><td colspan="7"><x-ui.skeleton :lines="4" label="Loading movements" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No movements found', 'No stock movement matches these filters.'], 'error' => 'Movements'])
            @include('partials.list-pager', ['label' => 'Movements pages'])
        </x-ui.card>
    </div>

    <template id="movement-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="date"></td>
            <td class="ub-cell-main"><span data-field="product"></span><span class="ub-muted ub-cell-sub" data-field="reason"></span></td>
            <td data-slot="type"></td>
            <td class="ub-num ub-nowrap" data-field="change"></td>
            <td class="ub-num ub-nowrap" data-field="balance"></td>
            <td class="ub-hide-medium" data-slot="reference"></td>
            <td class="ub-hide-medium" data-field="user"></td>
        </tr>
    </template>

    @include('inventory.partials.adjust-dialog')
</x-layouts.app>
