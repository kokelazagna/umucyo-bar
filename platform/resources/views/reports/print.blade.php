{{--
    F5 report print view (A4 landscape, always light, D-094). Every row of the period is loaded from
    GET reports/{slug} page by page (500 a page) up to PRINT_MAX rows; beyond that the page stops and
    suggests CSV. Summary and totals are the server's, over all rows. ?print=1 prints once filled.
--}}
<x-layouts.print :title="$report['title']" :organization="$shell['organization']['name'] ?? null">
    <x-slot:head>@vite('resources/js/pages/reports.js')</x-slot:head>

    <article class="ub-report-print" data-ub-report-print="{{ $report['slug'] }}">
        <p class="ub-muted ub-no-print" data-print-loading aria-live="polite">Loading the report…</p>
        <p class="ub-alert ub-alert--danger" role="alert" data-print-error hidden>The report could not be loaded. Check the connection and reload the page.</p>
        <p class="ub-alert ub-alert--warning" role="alert" data-print-too-many hidden></p>

        <div data-print-body hidden>
            <dl class="ub-report-print__meta ub-num">
                <div><dt>Period</dt><dd data-print-period></dd></div>
                <div><dt>Printed by</dt><dd>{{ $shell['user']['full_name'] ?? '' }}</dd></div>
                <div><dt>Rows</dt><dd data-print-rows></dd></div>
            </dl>
            <dl class="ub-report-print__summary ub-num" data-print-summary></dl>

            <div class="ub-invoice__scroll" role="region" aria-label="Report rows" tabindex="0">
                <table class="ub-invoice__items ub-report-print__table">
                    <caption class="ub-visually-hidden">{{ $report['title'] }}</caption>
                    <thead><tr data-print-head></tr></thead>
                    <tbody data-print-rows-body></tbody>
                    <tfoot><tr class="ub-report-totals" data-print-totals hidden></tr></tfoot>
                </table>
            </div>
            <div class="ub-report-notes" data-print-notes hidden></div>
            <p class="ub-invoice__foot">Amounts in Rwandan francs (RWF). Figures as recorded in Umucyo Bar on the print date.</p>
        </div>

        <div class="ub-row ub-no-print ub-invoice__actions">
            <x-ui.button variant="primary" icon="printer" data-print-now disabled>Print</x-ui.button>
            <x-ui.button href="{{ route('web.reports.show', $report['slug']) }}" data-print-back>Back to the report</x-ui.button>
        </div>
    </article>
</x-layouts.print>
