{{--
    F4a supplier page (legacy suppliers/form + suppliers/history). Details from GET suppliers/{id},
    saved with PUT suppliers/{id}; activate/deactivate with POST suppliers/{id}/toggle. History from
    GET suppliers/{id}/history: totals over non-cancelled purchases and the purchases, newest first.
--}}
<x-layouts.app :title="$supplier->name">
    <x-slot:head>@vite('resources/js/pages/suppliers.js')</x-slot:head>

    <div class="ub-stack" data-ub-supplier="{{ $supplier->id }}">
        <x-ui.breadcrumbs :items="['Suppliers' => route('web.suppliers.index'), $supplier->name => null]" />
        <x-ui.page-header :title="$supplier->name" description="Contact details and the purchases from this supplier.">
            <x-slot:actions>
                <span class="ub-badge ub-badge--neutral" data-supplier-status></span>
                <x-ui.button icon="ban" data-ub-open="supplier-toggle" data-supplier-toggle-open>Deactivate</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
        <x-ui.error-state title="The supplier could not be loaded" text="Check the connection, then try again." data-supplier-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-supplier-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-stack" data-supplier-body>
            <div class="ub-grid ub-dash__figures" aria-label="Purchases from this supplier">
                @foreach (['purchase_count' => 'Purchases', 'total_purchased' => 'Total bought', 'total_paid' => 'Paid', 'outstanding' => 'Still owed'] as $key => $label)
                    <div class="ub-card ub-stat">
                        <p class="ub-stat__label">{{ $label }}</p>
                        <p class="ub-stat__value ub-num" data-supplier-sum="{{ $key }}"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                    </div>
                @endforeach
            </div>

            <x-ui.card title="Details">
                <form class="ub-stack" data-ub-api="PUT suppliers/{{ $supplier->id }}" data-ub-success="event" data-supplier-form novalidate aria-busy="true">
                    <x-ui.form-alert />
                    @include('suppliers.partials.fields', ['prefix' => 'edit'])
                    <input type="hidden" name="status" value="active" data-supplier-status-field>
                    <div class="ub-form-actions">
                        <x-ui.button type="submit" variant="primary" icon="check">Save changes</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <div class="ub-stack" data-supplier-purchases-list>
            <x-ui.card title="Purchases" description="Newest first. Cancelled purchases are listed but not counted in the totals." :flush="true">
            <form class="ub-filter-bar ub-filter-bar--form ub-filter-bar--inset" data-list-form role="search" aria-label="Filter purchases">
                <div class="ub-field ub-filter-bar__search">
                    <label for="purchases-q" class="ub-field__label">Reference</label>
                    <input type="search" id="purchases-q" name="q" class="ub-input" autocomplete="off" placeholder="e.g. PUR-2026">
                </div>
                <x-ui.select name="status" id="purchases-status" label="Status" :options="['' => 'All', 'pending' => 'Draft', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled']" data-list-local />
                <x-ui.input type="date" name="from" id="purchases-from" label="From" data-list-local />
                <x-ui.input type="date" name="to" id="purchases-to" label="To" data-list-local />
                <div class="ub-filter-bar__actions">
                    @include('partials.list-size', ['id' => 'purchases'])
                    <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
                </div>
            </form>
                <x-ui.table caption="Purchases from this supplier" :caption-hidden="true" :list-body="true">
                    <x-slot:head>
                        <x-ui.th>Reference</x-ui.th>
                        <x-ui.th>Date</x-ui.th>
                        <x-ui.th :numeric="true">Total</x-ui.th>
                        <x-ui.th :numeric="true" class="ub-hide-narrow">Paid</x-ui.th>
                        <x-ui.th :numeric="true" class="ub-hide-narrow">Balance</x-ui.th>
                        <x-ui.th>Status</x-ui.th>
                        <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                    </x-slot:head>
                </x-ui.table>
                @include('partials.list-states', ['empty' => ['No purchases found', 'No purchase from this supplier matches these filters.'], 'error' => 'Purchases'])
                @include('partials.list-pager', ['label' => 'Purchases pages'])
            </x-ui.card>
            </div>
        </div>
    </div>

    <template id="supplier-purchase-row">
        <tr>
            <td><a class="ub-link ub-num" data-field="reference"></a></td>
            <td class="ub-num" data-field="date"></td>
            <td class="ub-num" data-field="total"></td>
            <td class="ub-num ub-hide-narrow" data-field="paid"></td>
            <td class="ub-num ub-hide-narrow" data-field="balance"></td>
            <td data-slot="status"></td>
            @include('partials.row-actions', ['actions' => ['view']])
        </tr>
    </template>

    <x-ui.modal id="supplier-toggle" title="Deactivate supplier" size="sm">
        <form class="ub-stack" data-ub-api="POST suppliers/{{ $supplier->id }}/toggle" data-ub-success="event" data-supplier-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-supplier-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" data-supplier-toggle-submit>Deactivate</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
