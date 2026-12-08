{{--
    F2a sales history (legacy sale/index). Rows come from GET sales (receipt search, status, sale-date
    range, newest first, paginated). The filters live in the URL so back/forward and links keep them.
--}}
<x-layouts.app title="Sales">
    <x-slot:head>@vite('resources/js/pages/sales.js')</x-slot:head>

    <x-ui.page-header title="Sales" description="Every sale of this organization, newest first. Open a sale to see its receipt.">
        @can('pos.sell')
            <x-slot:actions><x-ui.button variant="primary" icon="shopping-cart" href="{{ route('web.pos') }}">New sale</x-ui.button></x-slot:actions>
        @endcan
    </x-ui.page-header>

    <div class="ub-stack" data-ub-sales>
        <form class="ub-filter-bar ub-filter-bar--form" data-sales-filters role="search" aria-label="Filter sales">
            <div class="ub-field">
                <label for="sales-q" class="ub-field__label">Receipt number</label>
                <input type="search" id="sales-q" name="q" class="ub-input" autocomplete="off" placeholder="e.g. RCP-2026">
            </div>
            <x-ui.select name="status" id="sales-status" label="Status" :options="['' => 'All', 'completed' => 'Completed', 'cancelled' => 'Cancelled']" />
            <x-ui.input type="date" name="from" id="sales-from" label="From" />
            <x-ui.input type="date" name="to" id="sales-to" label="To" />
            <div class="ub-filter-bar__actions">
                <x-ui.button type="submit" variant="primary" icon="search">Apply</x-ui.button>
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Sales" :caption-hidden="true" data-sales-table>
                <x-slot:head>
                    <x-ui.th>Receipt</x-ui.th>
                    <x-ui.th>Date</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Customer</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Seller</x-ui.th>
                    <x-ui.th :numeric="true">Total</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">On credit</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                </x-slot:head>
                <tr data-sales-loading><td colspan="7"><x-ui.skeleton :lines="4" label="Loading sales" /></td></tr>
            </x-ui.table>
            <x-ui.empty-state title="No sales found" text="No sale matches these filters." variant="no-results" data-sales-empty hidden />
            <x-ui.error-state title="Sales could not be loaded" text="Check the connection, then try again." data-sales-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-sales-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        </x-ui.card>

        <nav class="ub-pager" aria-label="Sales pages" data-sales-pager hidden>
            <x-ui.button size="sm" icon="chevron-left" data-sales-prev>Previous</x-ui.button>
            <span class="ub-muted ub-num" data-sales-page aria-live="polite"></span>
            <x-ui.button size="sm" icon-right="chevron-right" data-sales-next>Next</x-ui.button>
        </nav>
    </div>

    <template id="sales-row">
        <tr>
            <td><a class="ub-link ub-num" data-field="receipt"></a></td>
            <td class="ub-num" data-field="date"></td>
            <td class="ub-hide-narrow" data-field="customer"></td>
            <td class="ub-hide-narrow" data-field="seller"></td>
            <td class="ub-num" data-field="total"></td>
            <td class="ub-num ub-hide-narrow" data-field="credit"></td>
            <td data-slot="status"></td>
        </tr>
    </template>
</x-layouts.app>
