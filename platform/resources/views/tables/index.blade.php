{{--
    F2b table floor (D-067/D-068). Every table by area with its state in words: free, open tab
    (amount due, since, waiter) or rounds waiting to be served. Data from GET tables (the legacy
    floor query); opening a tab is POST table-sessions. Floor setup (areas, tables) is F6.
--}}
<x-layouts.app title="Tables and tabs" :wide="true">
    <x-slot:head>@vite('resources/js/pages/tables.js')</x-slot:head>

    <div class="ub-stack" data-ub-floor>
        <x-ui.page-header title="Tables and tabs" description="Open a tab on a free table, or continue an open one.">
            <x-slot:actions><x-ui.button icon="refresh-cw" data-floor-refresh>Refresh</x-ui.button></x-slot:actions>
        </x-ui.page-header>

        <x-ui.filter-bar>
            <div class="ub-chips" role="group" aria-label="Areas" data-floor-areas></div>
            <x-slot:actions>
                <x-ui.switch name="floor_open_only" id="floor-open-only" label="Open tabs only" data-floor-open-only />
            </x-slot:actions>
        </x-ui.filter-bar>
        <p class="ub-muted" role="status" data-floor-summary></p>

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
        <section class="ub-stack ub-stack--sm">
            <h2 class="ub-floor-area__title"><span data-field="name"></span> <span class="ub-muted ub-num" data-field="meta"></span></h2>
            <div class="ub-floor" data-floor-tables></div>
        </section>
    </template>
    {{-- Markup of x-ui.table-tile: a free table is a button (opens a tab), an open one a link to its tab. --}}
    <template id="floor-free">
        <button type="button" class="ub-table-tile ub-table-tile--free">
            <span class="ub-table-tile__head">
                <span class="ub-table-tile__name" data-field="code"></span>
                <span class="ub-badge ub-badge--neutral" data-field="state">Free</span>
            </span>
            <span class="ub-table-tile__meta" data-field="meta"></span>
        </button>
    </template>
    <template id="floor-open">
        <a class="ub-table-tile ub-table-tile--open">
            <span class="ub-table-tile__head">
                <span class="ub-table-tile__name" data-field="code"></span>
                <span class="ub-badge ub-badge--primary" data-slot="state"><span class="ub-badge__dot" aria-hidden="true"></span><span data-field="state"></span></span>
            </span>
            <span class="ub-table-tile__total ub-num" data-field="total"></span>
            <span class="ub-table-tile__meta" data-field="meta"></span>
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
