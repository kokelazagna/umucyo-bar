{{--
    F3 dashboard (D-074/D-075): the home page. Every figure comes from GET /api/v1/dashboard?period=
    (B9, B13 periods); open tabs from GET tables (the F2b floor query). The page computes nothing
    except the open-tab total, the same display sum as the floor.
    A block is rendered only when the role may see it (@can), and the API leaves its data out anyway
    (B9 V5): money for reports.sales_money, stock value for reports.stock, recent sales for
    sales.view, open tabs for tables.serve, opening a cash session for cash.operate.
--}}
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::before(trim((string) $shell['user']['full_name']), ' ') ?: $shell['user']['username'];
    // Same period bar as the reports (owner, 2026-12-08). The first four are the API's periods; last month
    // and this year are sent as the D-085 custom range.
    $periods = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year'];
@endphp
<x-layouts.app title="Home" :wide="true">
    <x-slot:head>@vite('resources/js/pages/dashboard.js')</x-slot:head>

    <div class="ub-stack ub-dash" data-ub-dashboard>
        <x-ui.page-header :title="$greeting.', '.$first" :description="$shell['organization']['name'].' · '.ucfirst(str_replace('_', ' ', $shell['role']))">
            <x-slot:actions>
                @can('pos.sell')<x-ui.button variant="primary" icon="shopping-cart" href="{{ route('web.pos') }}">New sale</x-ui.button>@endcan
                @can('tables.serve')<x-ui.button icon="utensils-crossed" href="{{ route('web.tables.index') }}">Tables</x-ui.button>@endcan
                <x-ui.button icon="refresh-cw" data-dash-refresh>Refresh</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.alert variant="warning" title="You are offline" :live="true" data-dash-offline hidden>
            <p>The figures below are from <span data-dash-offline-time></span>. They refresh when the connection is back.</p>
        </x-ui.alert>
        <x-ui.error-state title="The dashboard could not be loaded" text="Check the connection, then try again." data-dash-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-dash-refresh>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-stack" data-dash-body aria-busy="true">
            @can('reports.sales_money')
                <section class="ub-stack ub-stack--sm" aria-labelledby="dash-period-title">
                    <h2 class="ub-visually-hidden" id="dash-period-title">Figures for the period</h2>
                    <div class="ub-card ub-period-bar">
                        <div class="ub-chips" role="group" aria-label="Period" data-dash-periods>
                            @foreach ($periods as $key => $label)
                                <button type="button" class="ub-chip" data-period="{{ $key }}" aria-pressed="{{ $key === 'today' ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        {{-- D-085: one day (the same date twice) or a range of at most a year, not after today. --}}
                        <form class="ub-period-bar__dates" id="dash-custom" data-dash-custom novalidate aria-label="Choose dates">
                            <div class="ub-field">
                                <label for="dash-from" class="ub-field__label">From</label>
                                <input type="date" id="dash-from" name="from" class="ub-input" required>
                            </div>
                            <div class="ub-field">
                                <label for="dash-to" class="ub-field__label">To</label>
                                <input type="date" id="dash-to" name="to" class="ub-input">
                            </div>
                        </form>
                        <p class="ub-field__error ub-period-bar__error" role="alert" data-dash-custom-error hidden></p>
                    </div>
                    <p class="ub-period-label" aria-live="polite"><x-ui.icon name="calendar" size="sm" /><span data-dash-range></span></p>

                    {{-- Markup of x-ui.stat-card, filled by the page script. --}}
                    <div class="ub-grid ub-dash__figures">
                        @foreach (['sales' => 'Sales', 'gross' => 'Gross profit', 'expenses' => 'Expenses', 'net' => 'Net profit'] as $key => $label)
                            <div class="ub-card ub-stat" data-dash-figure="{{ $key }}">
                                <p class="ub-stat__label">{{ $label }}</p>
                                <p class="ub-stat__value ub-num"><span data-field="value"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></span><span class="ub-stat__unit">RWF</span></p>
                                <p class="ub-muted ub-dash__note" data-field="note"></p>
                            </div>
                        @endforeach
                    </div>
                    <div class="ub-grid ub-grid--wide">
                    <x-ui.card title="Money in the period" description="Sales, cash received, purchases and expenses, in RWF.">
                        <div data-dash-flow><span class="ub-skeleton ub-skeleton--block" aria-hidden="true"></span></div>
                    </x-ui.card>
                    <x-ui.card>
                        <dl class="ub-dash__more">
                            <div><dt>Cash received</dt><dd class="ub-num" data-dash-more="cash"></dd><dd class="ub-muted ub-dash__note">Cash sales and cash debt payments in the period</dd></div>
                            <div><dt>Purchases</dt><dd class="ub-num" data-dash-more="purchases"></dd><dd class="ub-muted ub-dash__note">Saved and confirmed, not cancelled</dd></div>
                            <div><dt>Customer debts</dt><dd class="ub-num" data-dash-more="debts"></dd><dd class="ub-muted ub-dash__note">Owed now by all customers, not a period figure</dd></div>
                        </dl>
                    </x-ui.card>
                    </div>
                </section>
            @endcan

            <div class="{{ auth()->user()->can('reports.sales_money') ? 'ub-grid ub-grid--wide' : 'ub-dash__pair' }}">
                @can('reports.sales_money')
                    <x-ui.card title="Sales, last 7 days" description="Completed sales per day, in RWF. This chart does not follow the period.">
                        <div data-dash-chart><span class="ub-skeleton ub-skeleton--block" aria-hidden="true"></span></div>
                    </x-ui.card>
                @endcan
                <div class="ub-stack ub-dash__side">
                    <x-ui.card title="Cash session">
                        <div class="ub-stack ub-stack--sm" data-dash-cash>
                            <p data-dash-cash-text><span class="ub-skeleton ub-skeleton--short" aria-hidden="true"></span></p>
                            @can('cash.operate')
                                <div><x-ui.button size="sm" variant="primary" icon="wallet" data-ub-open="pos-open-session" data-dash-cash-open hidden>Open cash session</x-ui.button></div>
                            @endcan
                        </div>
                    </x-ui.card>
                    @can('tables.serve')
                        <x-ui.card title="Open tabs">
                            <x-slot:actions><x-ui.link href="{{ route('web.tables.index') }}">Floor</x-ui.link></x-slot:actions>
                            <p class="ub-dash__big ub-num" data-dash-tabs><span class="ub-skeleton ub-skeleton--short" aria-hidden="true"></span></p>
                            <p class="ub-muted ub-dash__note" data-dash-tabs-note></p>
                        </x-ui.card>
                    @endcan
                </div>
            </div>

            @can('sales.view')
                <x-ui.card title="Recent sales" :flush="true">
                    <x-slot:actions><x-ui.link href="{{ route('web.sales.index') }}">View all</x-ui.link></x-slot:actions>
                    <x-ui.table caption="Recent sales" :caption-hidden="true" body="data-dash-recent">
                        <x-slot:head><x-ui.th>Receipt</x-ui.th><x-ui.th class="ub-hide-narrow">Time</x-ui.th><x-ui.th :numeric="true" class="ub-hide-narrow">On credit</x-ui.th><x-ui.th :numeric="true">Total</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
                    </x-ui.table>
                    <p class="ub-muted ub-dash__empty" data-dash-recent-empty hidden>No sales yet. Sales appear here as soon as they are recorded.</p>
                </x-ui.card>
            @endcan

            <div class="ub-grid ub-grid--wide">
                <x-ui.card title="Low stock" description="Products at or below their minimum level, in base units.">
                    <x-slot:actions><x-ui.badge variant="neutral" data-dash-low-count>–</x-ui.badge></x-slot:actions>
                    <ul class="ub-dash__list" data-dash-low></ul>
                    <p class="ub-muted ub-dash__empty" data-dash-low-empty hidden>All products are above their minimum level.</p>
                </x-ui.card>
                <x-ui.card title="Stock">
                    <dl class="ub-dash__more ub-dash__more--compact">
                        @can('reports.stock')
                            <div><dt>Stock value at cost</dt><dd class="ub-num" data-dash-stock="value"></dd></div>
                        @endcan
                        <div><dt>Products</dt><dd class="ub-num" data-dash-stock="products"></dd></div>
                        <div><dt>Units in stock</dt><dd class="ub-num" data-dash-stock="units"></dd></div>
                    </dl>
                    <h3 class="ub-dash__subtitle">Products per category</h3>
                    <div data-dash-categories></div>
                    <p class="ub-muted ub-dash__empty" data-dash-categories-empty hidden>No products in any category yet.</p>
                </x-ui.card>
            </div>
        </div>
        <p class="ub-muted ub-dash__updated" role="status" data-dash-updated></p>
    </div>

    <template id="dash-recent-row">
        <tr>
            <td><a class="ub-link ub-num" data-field="receipt"></a></td>
            <td class="ub-hide-narrow" data-field="time"></td>
            <td class="ub-num ub-hide-narrow"><span data-field="credit"></span><span class="ub-muted ub-cell-sub" data-field="customer"></span></td>
            <td class="ub-num" data-field="total"></td>
            <td data-slot="status"></td>
        </tr>
    </template>
    <template id="dash-list-item">
        <li class="ub-dash__item">
            <span class="ub-dash__item-main"><span data-field="name"></span><span class="ub-muted ub-dash__note" data-field="sub"></span></span>
            <span class="ub-num ub-dash__item-value" data-field="value"></span>
        </li>
    </template>

    @can('cash.operate')
        @include('pos.partials.cash-session-dialog')
    @endcan
</x-layouts.app>
