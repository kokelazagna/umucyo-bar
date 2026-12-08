{{--
    F4a suppliers (legacy suppliers/index). Rows from GET suppliers (status filter, newest first, with
    purchase count, total purchased and outstanding balance over non-cancelled purchases). A new
    supplier is added in a dialog (POST suppliers) and opens on its page.
--}}
<x-layouts.app title="Suppliers">
    <x-slot:head>@vite('resources/js/pages/suppliers.js')</x-slot:head>

    <x-ui.page-header title="Suppliers" description="Who the bar buys from, with what was bought and what is still owed to them.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="supplier-new">New supplier</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-suppliers>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter suppliers">
            <div class="ub-field ub-filter-bar__search">
                <label for="suppliers-q" class="ub-field__label">Search</label>
                <input type="search" id="suppliers-q" name="q" class="ub-input" autocomplete="off" placeholder="Name, business, phone or e-mail">
            </div>
            <x-ui.select name="status" id="suppliers-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive']" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'suppliers'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        @include('partials.list-bulk', ['noun' => ['supplier', 'suppliers']])
        <x-ui.card :flush="true">
            <x-ui.table caption="Suppliers" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th class="ub-table__select"><label class="ub-check"><input type="checkbox" data-list-select-all aria-label="Select all suppliers on this page" disabled></label></x-ui.th>
                    <x-ui.th>Supplier</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Phone</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-medium">Purchases</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-medium">Total bought</x-ui.th>
                    <x-ui.th :numeric="true">Still owed</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="8"><x-ui.skeleton :lines="3" label="Loading suppliers" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No suppliers found', 'Add the first supplier with “New supplier”.'], 'error' => 'Suppliers'])
            @include('partials.list-pager', ['label' => 'Suppliers pages'])
        </x-ui.card>
    </div>

    <template id="suppliers-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="business"></span></td>
            <td class="ub-hide-narrow ub-num" data-field="phone"></td>
            <td class="ub-num ub-hide-medium" data-field="count"></td>
            <td class="ub-num ub-hide-medium" data-field="total"></td>
            <td class="ub-num" data-field="owed"></td>
            <td data-slot="status"></td>
            @include('partials.row-actions')
        </tr>
    </template>

    <x-ui.modal id="supplier-new" title="New supplier" size="md">
        <form class="ub-stack" data-ub-api="POST suppliers" data-ub-success="event" data-supplier-new-form novalidate>
            <x-ui.form-alert />
            @include('suppliers.partials.fields', ['prefix' => 'new'])
            <input type="hidden" name="status" value="active">
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Add supplier</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
