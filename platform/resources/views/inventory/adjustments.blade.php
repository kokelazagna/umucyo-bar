{{--
    F4b stock adjustments (legacy stock/adjustments). Rows from GET stock/adjustments (type, from, to),
    newest first, with the value at the average cost of the moment, as the server computes it.
--}}
<x-layouts.app title="Stock adjustments">
    <x-slot:head>@vite('resources/js/pages/inventory.js')</x-slot:head>

    <x-ui.page-header title="Inventory" description="Stock in base units, every movement with its balance, and manual adjustments.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="stock-adjust" data-adjust-new>New adjustment</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-inventory="adjustments">
        @include('inventory.partials.subnav')
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form aria-label="Filter adjustments">
            <x-ui.select name="type" id="adjustments-type" label="Type" :options="['' => 'All types', 'damaged' => 'Damaged', 'expired' => 'Expired', 'missing' => 'Missing', 'returned' => 'Returned', 'correction' => 'Correction']" />
            <x-ui.input type="date" name="from" id="adjustments-from" label="From" />
            <x-ui.input type="date" name="to" id="adjustments-to" label="To" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'adjustments'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Stock adjustments" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Date</x-ui.th>
                    <x-ui.th>Product</x-ui.th>
                    <x-ui.th>Type</x-ui.th>
                    <x-ui.th :numeric="true">Change</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Value</x-ui.th>
                    <x-ui.th class="ub-hide-medium">By</x-ui.th>
                </x-slot:head>
                <tr><td colspan="6"><x-ui.skeleton :lines="4" label="Loading adjustments" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No adjustments found', 'No adjustment matches these filters. Record one with “New adjustment”.'], 'error' => 'Adjustments'])
            @include('partials.list-pager', ['label' => 'Adjustments pages'])
        </x-ui.card>
    </div>

    <template id="adjustment-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="date"></td>
            <td class="ub-cell-main"><span data-field="product"></span><span class="ub-muted ub-cell-sub" data-field="reason"></span></td>
            <td data-slot="type"></td>
            <td class="ub-num ub-nowrap" data-field="change"></td>
            <td class="ub-num ub-hide-narrow" data-field="value"></td>
            <td class="ub-hide-medium" data-field="user"></td>
        </tr>
    </template>

    @include('inventory.partials.adjust-dialog')
</x-layouts.app>
