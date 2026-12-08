{{--
    F5 one report (legacy reports/show) over GET reports/{slug}?from&to&page&per_page (B9). The API
    answers the columns, one page of rows, and totals and summary over ALL rows of the period; the page
    shows them as sent and computes nothing. Range reports have period presets and from/to dates (in
    the URL); snapshot reports are "as of today". Excel and CSV are fetched with the session from
    GET reports/{slug}/export (the server writes the report_export audit row), so a refusal shows as a
    message. Print opens the print view with all rows of the period.
--}}
@php
    $range = $report['kind'] === 'range';
    // Charts (D-094, extended by the owner on 2026-12-08: "add more different charts where necessary"):
    // each bar is one value the API sent; the page only orders and cuts the list to the largest ten.
    [$chart, $chartTitle] = [
        'daily_sales' => ['methods', 'Collected by payment method'],
        'weekly_sales' => ['revenue', 'Revenue per week'],
        'monthly_sales' => ['revenue', 'Revenue per month'],
        'gross_profit' => ['profit', 'Gross profit per day'],
        'product_sales' => ['top', 'Top 10 products by revenue'],
        'stock_balance' => ['top', 'Top 10 products by stock value (cost)'],
        'customer_debt' => ['top', 'Customers who owe the most'],
        'supplier_balance' => ['top', 'Largest balances owed to suppliers'],
        'daily_expense' => ['categories', 'Expenses by category'],
    ][$report['slug']] ?? ['', ''];
    $presets = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year'];
@endphp
<x-layouts.app :title="$report['title']">
    <x-slot:head>@vite('resources/js/pages/reports.js')</x-slot:head>

    <x-ui.page-header :title="$report['title']" :description="$report['desc']">
        <x-slot:breadcrumbs><x-ui.breadcrumbs :items="['Reports' => route('web.reports.index'), $report['title'] => null]" /></x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button icon="printer" href="{{ route('web.reports.print', $report['slug']) }}" data-report-print-link>Print</x-ui.button>
            <x-ui.button icon="download" data-report-export="xlsx">Excel</x-ui.button>
            <x-ui.button icon="download" data-report-export="csv">CSV</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-report="{{ $report['slug'] }}" data-kind="{{ $report['kind'] }}" data-chart="{{ $chart }}">
        @if ($range)
            <section class="ub-card ub-period-bar" aria-labelledby="report-period-title">
                <h2 class="ub-visually-hidden" id="report-period-title">Period</h2>
                <div class="ub-chips" role="group" aria-label="Quick periods" data-report-presets>
                    @foreach ($presets as $key => $label)
                        <button type="button" class="ub-chip" data-preset="{{ $key }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                </div>
                <form class="ub-period-bar__dates" data-list-form aria-label="Choose dates" novalidate>
                    <x-ui.input type="date" name="from" id="report-from" label="From" />
                    <x-ui.input type="date" name="to" id="report-to" label="To" />
                </form>
            </section>
        @endif

        <p class="ub-period-label" aria-live="polite"><x-ui.icon name="calendar" size="sm" /><span data-period-text>Loading…</span></p>

        <section aria-label="Summary" class="ub-report-figures" data-report-summary aria-busy="true">
            @for ($i = 0; $i < 3; $i++)<x-ui.stat-card label="Loading" :loading="true" />@endfor
        </section>

        @if ($chart)
            <x-ui.card :title="$chartTitle" data-report-chart-card hidden>
                <div data-report-chart></div>
                <p class="ub-muted ub-report-chart-note" data-report-chart-note hidden></p>
            </x-ui.card>
        @endif

        <x-ui.card :flush="true">
            <div class="ub-report-toolbar">
                <p class="ub-muted" data-report-rows></p>
                @include('partials.list-size', ['id' => 'report'])
            </div>
            <x-ui.table :caption="$report['title']" :caption-hidden="true" :list-body="true" class="ub-table--dense ub-report-table">
                <x-slot:head><th scope="col" data-report-head>…</th></x-slot:head>
                <x-slot:foot><tr class="ub-report-totals" data-report-totals hidden></tr></x-slot:foot>
                <tr><td><x-ui.skeleton :lines="3" label="Loading the report" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => [$range ? 'Nothing in this period' : 'Nothing to show', $range ? 'Choose another period above.' : 'There is nothing to list today.'], 'error' => 'The report'])
            @include('partials.list-pager', ['label' => 'Report pages'])
        </x-ui.card>

        <div class="ub-report-notes" data-report-notes hidden></div>
    </div>

    <template id="report-figure">
        <div class="ub-card ub-stat">
            <p class="ub-stat__label" data-field="label"></p>
            <p class="ub-stat__value ub-num" data-field="value"></p>
            <p class="ub-stat__trend" data-field="sign" hidden></p>
        </div>
    </template>
</x-layouts.app>
