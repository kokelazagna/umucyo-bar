{{--
    F2b table floor (D-067/D-068), redesigned 2026-12-08 (owner: "this page is not designed well"): figures
    of the floor, area filter with a legend, one card per area and tiles with their state in words and a
    clear action: free (open a tab), open tab (amount due, since, waiter) or a round waiting to be served. Data from GET tables (the legacy
    floor query); opening a tab is POST table-sessions. D-105: a waiter's GET tables holds only their tables; tiles name the
    assigned waiters; Floor setup (areas, tables, waiters) is /tables/setup.
--}}
<x-layouts.app title="Tables and tabs" :wide="true">
    <x-slot:head>@vite('resources/js/pages/tables.js')</x-slot:head>

    {{-- D-102: a waiter's new tab is assigned to them by default (they can still choose another). --}}
    <div class="ub-stack" data-ub-floor data-self-assign="{{ Gate::allows('tables.serve') ? '' : auth()->id() }}">
        <x-ui.page-header title="Tables and tabs" description="The floor at a glance: open a tab on a free table, or continue an open one.">
            <x-slot:actions>
                @can('pos.sell')<x-ui.button icon="shopping-cart" href="{{ route('web.pos') }}">Counter sale</x-ui.button>@endcan
                <x-ui.button variant="primary" icon="concierge-bell" href="{{ route('web.tables.order') }}">Take an order</x-ui.button>
                @can('settings.manage')<x-ui.button icon="layout-grid" href="{{ route('web.tables.setup') }}">Floor setup</x-ui.button>@endcan
                <x-ui.button icon="refresh-cw" data-floor-refresh>Refresh</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        {{-- Figures of the floor, worked out in the page from GET tables (no other source). --}}
        <div class="ub-floor-stats" aria-label="Floor summary">
            @foreach (['open' => ['Open tabs', 'utensils-crossed'], 'due' => ['Amount due', 'banknote'], 'drafts' => ['Rounds to serve', 'concierge-bell'], 'free' => ['Free tables', 'check']] as $key => [$label, $icon])
                <div class="ub-card ub-floor-stat ub-floor-stat--{{ $key }}">
                    <span class="ub-floor-stat__icon"><x-ui.icon :name="$icon" /></span>
                    <div>
                        <p class="ub-floor-stat__label">{{ $label }}</p>
                        <p class="ub-floor-stat__value ub-num" data-floor-stat="{{ $key }}"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="ub-visually-hidden" role="status" data-floor-summary></p>

        <div class="ub-floor-toolbar">
            <div class="ub-chips" role="group" aria-label="Areas" data-floor-areas></div>
            <ul class="ub-floor-legend" aria-label="Legend">
                <li><span class="ub-floor-legend__dot ub-floor-legend__dot--free" aria-hidden="true"></span>Free</li>
                <li><span class="ub-floor-legend__dot ub-floor-legend__dot--open" aria-hidden="true"></span>Open tab</li>
                <li><span class="ub-floor-legend__dot ub-floor-legend__dot--drafts" aria-hidden="true"></span>Round to serve</li>
                <li><span class="ub-floor-legend__dot ub-floor-legend__dot--out" aria-hidden="true"></span>Out of service</li>
            </ul>
            <x-ui.switch name="floor_open_only" id="floor-open-only" label="Open tabs only" data-floor-open-only />
        </div>

        <div class="ub-stack" data-floor-body aria-busy="true">
            <div class="ub-floor">
                @for ($i = 0; $i < 8; $i++)<span class="ub-skeleton ub-skeleton--tile" aria-hidden="true"></span>@endfor
            </div>
        </div>
        <x-ui.empty-state title="No tables yet" text="Service areas and tables are set up in Administration (coming with F6). Sales at the counter use the point of sale." data-floor-empty hidden />
        <x-ui.empty-state title="No open tabs" text="Every table is free. Turn off “Open tabs only” to open one." variant="no-results" data-floor-none-open hidden />
        <x-ui.error-state title="The floor could not be loaded" text="Check the connection, then try again." data-floor-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-floor-refresh>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>
    </div>

    <template id="floor-area">
        <section class="ub-card ub-floor-area">
            <header class="ub-floor-area__head">
                <h2 class="ub-floor-area__title" data-field="name"></h2>
                <p class="ub-muted ub-num ub-floor-area__meta" data-field="meta"></p>
            </header>
            <div class="ub-floor" data-floor-tables></div>
        </section>
    </template>
    {{-- A free table is a button (opens a tab), an open one a link to its tab. --}}
    <template id="floor-free">
        <button type="button" class="ub-table-tile ub-table-tile--free">
            <span class="ub-table-tile__head">
                <span class="ub-table-tile__name" data-field="code"></span>
                <span class="ub-table-tile__state"><span class="ub-table-tile__dot" aria-hidden="true"></span><span data-field="state">Free</span></span>
            </span>
            <span class="ub-table-tile__meta"><x-ui.icon name="users" size="sm" /><span data-field="meta"></span></span>
            <span class="ub-table-tile__cta"><x-ui.icon name="plus" size="sm" />Open a tab</span>
        </button>
    </template>
    <template id="floor-open">
        <a class="ub-table-tile ub-table-tile--open">
            <span class="ub-table-tile__head">
                <span class="ub-table-tile__name" data-field="code"></span>
                <span class="ub-table-tile__state" data-slot="state"><span class="ub-table-tile__dot" aria-hidden="true"></span><span data-field="state"></span></span>
            </span>
            <span class="ub-table-tile__total ub-num" data-field="total"></span>
            <span class="ub-table-tile__meta"><x-ui.icon name="calendar" size="sm" /><span data-field="meta"></span></span>
            <span class="ub-table-tile__cta">View tab<x-ui.icon name="chevron-right" size="sm" /></span>
        </a>
    </template>

    <x-ui.modal id="floor-open-tab" title="Open a tab" size="sm">
        <form class="ub-stack" data-floor-open-form novalidate>
            <p class="ub-muted" data-floor-open-text></p>
            <x-ui.form-alert />
            <div class="ub-field">
                <label for="floor-waiter" class="ub-field__label">Waiter <span class="ub-muted">(optional)</span></label>
                <select id="floor-waiter" name="waiter_id" class="ub-select" data-floor-waiter>
                    <option value="0">No waiter assigned</option>
                </select>
            </div>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="utensils-crossed" data-floor-open-submit>Open tab</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
