{{--
    F4c customers (legacy customers/index). Rows from GET customers (q: name, phone or code; status; debt=1
    owing only; newest first). Customers are the people who may buy on credit (D-071). A new customer is
    added in a dialog (POST customers) and opens on its page. Deactivate / activate (customers.toggle,
    manager) through the list's confirmation; never deleted.
--}}
@php($canToggle = Gate::allows('customers.toggle'))
<x-layouts.app title="Customers and debts">
    <x-slot:head>@vite('resources/js/pages/customers.js')</x-slot:head>

    <x-ui.page-header title="Customers and debts" description="People who buy on credit: what they owe, their limit and their payments.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="customer-new">New customer</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-customers data-can-toggle="{{ $canToggle ? '1' : '0' }}">
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter customers">
            <div class="ub-field ub-filter-bar__search">
                <label for="customers-q" class="ub-field__label">Search</label>
                <input type="search" id="customers-q" name="q" class="ub-input" autocomplete="off" placeholder="Name, phone or code">
            </div>
            <x-ui.select name="status" id="customers-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive', 'blocked' => 'Blocked']" />
            <x-ui.switch name="debt" id="customers-debt" label="Owing only" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'customers'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        @if ($canToggle)
            @include('partials.list-bulk', ['noun' => ['customer', 'customers']])
        @endif
        <x-ui.card :flush="true">
            <x-ui.table caption="Customers" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    @if ($canToggle)
                        <x-ui.th class="ub-table__select"><label class="ub-check"><input type="checkbox" data-list-select-all aria-label="Select all customers on this page" disabled></label></x-ui.th>
                    @endif
                    <x-ui.th>Customer</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Phone</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-medium">Credit limit</x-ui.th>
                    <x-ui.th :numeric="true">Owes</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="{{ $canToggle ? 7 : 6 }}"><x-ui.skeleton :lines="3" label="Loading customers" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No customers found', 'Add one with “New customer”, or change the filters.'], 'error' => 'Customers'])
            @include('partials.list-pager', ['label' => 'Customers pages'])
        </x-ui.card>
    </div>

    <template id="customers-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="code"></span></td>
            <td class="ub-hide-narrow ub-num" data-field="phone"></td>
            <td class="ub-num ub-hide-medium" data-field="limit"></td>
            <td class="ub-num" data-slot="owes"></td>
            <td data-slot="status"></td>
            @include('partials.row-actions', ['actions' => $canToggle ? ['view', 'edit', 'toggle'] : ['view', 'edit']])
        </tr>
    </template>

    <x-ui.modal id="customer-new" title="New customer" description="A customer is needed to put part of a bill on credit." size="md">
        <form class="ub-stack" data-ub-api="POST customers" data-ub-success="event" data-customer-new-form novalidate>
            <x-ui.form-alert />
            @include('customers.partials.fields', ['prefix' => 'new'])
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Add customer</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
