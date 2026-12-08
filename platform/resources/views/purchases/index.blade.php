{{--
    F4b purchases (legacy purchases/index). Rows from GET purchases (reference, supplier, status, from,
    to), newest purchase date first. A purchase is a draft until confirmed (stock in); it is cancelled,
    never deleted.
--}}
<x-layouts.app title="Purchases">
    <x-slot:head>@vite('resources/js/pages/purchases.js')</x-slot:head>

    <x-ui.page-header title="Purchases" description="Goods bought from suppliers: a draft until the goods arrive and it is confirmed, then paid.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" href="{{ route('web.purchases.create') }}">New purchase</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-purchases>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter purchases">
            <div class="ub-field ub-filter-bar__search">
                <label for="purchases-q" class="ub-field__label">Reference</label>
                <input type="search" id="purchases-q" name="q" class="ub-input" autocomplete="off" placeholder="e.g. PUR-2026">
            </div>
            <x-ui.select name="supplier" id="purchases-supplier" label="Supplier" :options="['' => 'All suppliers']" data-purchases-suppliers />
            <x-ui.select name="status" id="purchases-status" label="Status" :options="['' => 'All', 'pending' => 'Draft', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled']" />
            <x-ui.input type="date" name="from" id="purchases-from" label="From" />
            <x-ui.input type="date" name="to" id="purchases-to" label="To" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'purchases'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Purchases" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Reference</x-ui.th>
                    <x-ui.th>Products</x-ui.th>
                    <x-ui.th :numeric="true">Quantity</x-ui.th>
                    <x-ui.th :numeric="true">Buying price</x-ui.th>
                    <x-ui.th :numeric="true">Total</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-wide">Paid</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow ub-hide-medium">Balance</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="9"><x-ui.skeleton :lines="4" label="Loading purchases" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No purchases found', 'No purchase matches these filters. Record one with “New purchase”.'], 'error' => 'Purchases'])
            @include('partials.list-pager', ['label' => 'Purchases pages'])
        </x-ui.card>
    </div>

    <template id="purchase-row">
        <tr>
            <td class="ub-cell-main">
                <a class="ub-link ub-num" data-field="reference"></a>
                <span class="ub-muted ub-cell-sub" data-field="when"></span>
            </td>
            <td><ul class="ub-cell-lines" data-lines="product"></ul></td>
            <td class="ub-num"><ul class="ub-cell-lines" data-lines="quantity"></ul></td>
            <td class="ub-num"><ul class="ub-cell-lines" data-lines="cost"></ul></td>
            <td class="ub-num" data-field="total"></td>
            <td class="ub-num ub-hide-wide" data-field="paid"></td>
            <td class="ub-num ub-hide-narrow ub-hide-medium" data-field="balance"></td>
            <td><div class="ub-badge-stack" data-slot="status"></div></td>
            @include('partials.row-actions', ['actions' => ['view'], 'extra' => view('partials.row-action-receipt', ['label' => 'Invoice'])->render()])
        </tr>
    </template>
</x-layouts.app>
