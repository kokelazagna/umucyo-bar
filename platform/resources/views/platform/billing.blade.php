{{--
    D-115 step C: billing records kept by hand over GET/POST platform/invoices. Invoices per organization and
    period (plan price) plus the set-up fee once; payments are recorded on the invoice page. No money passes
    through the app; VAT not applicable. Figures: outstanding and overdue now, invoiced and collected in the period.
--}}
<x-layouts.platform title="Billing">
    <x-slot:head>@vite('resources/js/pages/platform-billing.js')</x-slot:head>

    <x-ui.page-header title="Billing" description="Invoices to organizations and the payments you record. No money passes through the app.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-ub-open="invoice-new" data-invoice-new>New invoice</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-billing>
        @include('platform.partials.billing-figures')

        <form class="ub-card ub-platform-filters ub-platform-filters--billing" data-list-form aria-label="Invoice filters">
            <x-ui.select name="status" id="billing-status" label="Invoices" :options="['all' => 'All', 'issued' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Void']" />
            <div class="ub-field">
                <label for="billing-q" class="ub-field__label">Search</label>
                <input type="search" id="billing-q" name="q" class="ub-input" autocomplete="off" placeholder="Invoice number or organization" maxlength="100">
            </div>
            <x-ui.date-range :from="now()->startOfMonth()->format('Y-m-d')" :to="now()->format('Y-m-d')" legend="Period for the figures" class="ub-platform-filters__wide" />
        </form>

        <x-ui.card :flush="true">
            <x-slot:actions>@include('partials.list-size', ['id' => 'billing'])</x-slot:actions>
            <x-ui.table caption="Invoices" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Invoice</x-ui.th>
                    <x-ui.th>Organization</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Issued</x-ui.th>
                    <x-ui.th>Due</x-ui.th>
                    <x-ui.th :numeric="true">Total</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Balance</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                </x-slot:head>
                <tr><td colspan="7"><x-ui.skeleton :lines="4" label="Loading invoices" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No invoices here', 'Issue the first invoice with New invoice, or change the filters.'], 'error' => 'The invoices'])
            @include('partials.list-pager', ['label' => 'Invoice pages'])
        </x-ui.card>
    </div>

    <template id="invoice-row">
        <tr>
            <td class="ub-nowrap"><a class="ub-link" data-field="number"></a></td>
            <td data-slot="organization"></td>
            <td class="ub-hide-narrow ub-nowrap" data-field="issued"></td>
            <td class="ub-nowrap" data-field="due"></td>
            <td class="ub-num ub-nowrap" data-field="total"></td>
            <td class="ub-num ub-nowrap ub-hide-narrow" data-field="balance"></td>
            <td data-slot="status"></td>
        </tr>
    </template>

    @include('platform.partials.invoice-new')
</x-layouts.platform>
