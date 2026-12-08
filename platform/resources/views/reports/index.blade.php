{{--
    F5 report library (legacy reports/index). The catalogue entries the role may open, grouped as the API
    groups them (GET reports): Sales, Purchases and stock, Money. Static metadata only; every figure is
    loaded on the report page. The search filters the titles in the page.
--}}
@php
    $icons = ['Sales' => 'receipt', 'Purchases and stock' => 'boxes', 'Money' => 'wallet'];
    $count = array_sum(array_map('count', $groups));
@endphp
<x-layouts.app title="Reports">
    <x-slot:head>@vite('resources/js/pages/reports.js')</x-slot:head>

    <x-ui.page-header title="Reports" description="Sales, stock and money over a period, ready to print or download for Excel." />

    <div class="ub-stack" data-ub-reports>
        <div class="ub-filter-bar">
            <div class="ub-search ub-report-search">
                <label for="reports-search" class="ub-visually-hidden">Find a report</label>
                <x-ui.icon name="search" size="sm" class="ub-search__icon" />
                <input type="search" id="reports-search" class="ub-input" placeholder="Find a report…" autocomplete="off" data-report-search>
            </div>
            <p class="ub-muted ub-num" data-report-count aria-live="polite">{{ $count }} {{ $count === 1 ? 'report' : 'reports' }}</p>
        </div>

        <div class="ub-report-groups">
            @foreach ($groups as $group => $reports)
                <x-ui.card :title="$group" :flush="true" class="ub-report-group" data-report-group>
                    <ul class="ub-report-list" role="list">
                        @foreach ($reports as $report)
                            <li data-report-item data-search="{{ strtolower($report['title'].' '.$report['desc']) }}">
                                <a class="ub-report-link" href="{{ route('web.reports.show', $report['slug']) }}">
                                    <span class="ub-report-link__icon"><x-ui.icon :name="$icons[$group] ?? 'chart-column'" size="sm" /></span>
                                    <span class="ub-report-link__text">
                                        <span class="ub-report-link__title">{{ $report['title'] }}</span>
                                        <span class="ub-report-link__desc">{{ $report['desc'] }}</span>
                                    </span>
                                    <span class="ub-badge ub-badge--neutral">{{ $report['kind'] === 'snapshot' ? 'Today' : 'Period' }}</span>
                                    <x-ui.icon name="chevron-right" size="sm" class="ub-report-link__go" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endforeach
        </div>
        <x-ui.empty-state title="No report matches" text="Try another word, such as “sales”, “stock” or “profit”." variant="no-results" data-report-none hidden />
    </div>
</x-layouts.app>
