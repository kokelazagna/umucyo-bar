{{--
    D-105 Floor setup (WAITER_AREAS_PROPOSAL.md §4a), `settings.manage` (owner, manager): service areas,
    their tables, and which waiters work where. A waiter put on an area gets every table in it; a waiter
    put on a single table gets that table. Over the accepted B8 area and table endpoints and the D-105
    `waiter-assignments` endpoints; the page computes nothing and the server checks every change.
--}}
<x-layouts.app title="Floor setup">
    <x-slot:head>@vite('resources/js/pages/floor-setup.js')</x-slot:head>
    <x-ui.page-header title="Floor setup" description="Service areas, their tables, and the waiters who serve them. A waiter only sees and serves the tables given to them here.">
        <x-slot:actions>
            <x-ui.button icon="plus" data-setup-new-table>Add table</x-ui.button>
            <x-ui.button variant="primary" icon="plus" data-setup-new-area>Add area</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-floor-setup>
        <x-ui.alert variant="info" title="How waiters are given tables" data-setup-help>
            <p>Put a waiter on an <strong>area</strong> to give them every table in it, or on a <strong>single table</strong>. Several waiters can share an area. Tables in an area with no waiter are served by the cashier and the manager.</p>
        </x-ui.alert>
        <x-ui.alert variant="warning" title="No waiter accounts yet" data-setup-no-waiters hidden>
            <p>Add a user with the role <strong>Waiter</strong> in Administration → Users, then come back to give them tables.</p>
        </x-ui.alert>

        <div data-setup-loading><x-ui.skeleton :lines="6" label="Loading the floor" /></div>
        <x-ui.error-state title="The floor could not be loaded" data-setup-error hidden>
            <x-ui.button icon="refresh-cw" data-setup-retry>Try again</x-ui.button>
        </x-ui.error-state>
        <x-ui.empty-state title="No service areas yet" text="Add your areas with the names your staff use (Terrace, VIP lounge, Garden…), then the tables in each one." data-setup-empty hidden />
        <div class="ub-stack" data-setup-areas></div>
    </div>

    {{-- One area card. --}}
    <template id="setup-area">
        <section class="ub-card ub-setup-area">
            <header class="ub-setup-area__head">
                <div>
                    <h2 class="ub-card__title"><span data-field="name"></span> <span data-slot="state"></span></h2>
                    <p class="ub-card__desc" data-field="summary"></p>
                </div>
                <x-ui.button size="sm" icon="pencil" data-area-edit>Edit area</x-ui.button>
            </header>
            <div class="ub-setup-waiters">
                <p class="ub-setup-waiters__label">Waiters on this area</p>
                <div class="ub-setup-chips" data-slot="waiters"></div>
                <form class="ub-setup-assign" data-assign-form novalidate>
                    <label class="ub-visually-hidden" data-assign-label>Add a waiter to this area</label>
                    <select class="ub-select" name="user_id" data-assign-select></select>
                    <x-ui.button type="submit" size="sm" icon="user-plus">Add</x-ui.button>
                </form>
            </div>
            <div class="ub-table-wrap">
                <table class="ub-table ub-table--dense">
                    <caption class="ub-visually-hidden" data-field="caption"></caption>
                    <thead><tr><th scope="col">Table</th><th scope="col" class="ub-num">Seats</th><th scope="col">Status</th><th scope="col">Waiters on this table</th><th scope="col"><span class="ub-visually-hidden">Actions</span></th></tr></thead>
                    <tbody data-slot="tables"></tbody>
                </table>
            </div>
        </section>
    </template>

    <template id="setup-table-row">
        <tr>
            <th scope="row" class="ub-nowrap" data-field="code"></th>
            <td class="ub-num" data-field="capacity"></td>
            <td data-slot="status"></td>
            <td>
                <div class="ub-setup-chips" data-slot="waiters"></div>
                <form class="ub-setup-assign ub-setup-assign--table" data-assign-form novalidate>
                    <label class="ub-visually-hidden" data-assign-label>Add a waiter to this table</label>
                    <select class="ub-select" name="user_id" data-assign-select></select>
                    <x-ui.button type="submit" size="sm" variant="tertiary" icon="user-plus">Add</x-ui.button>
                </form>
            </td>
            <td class="ub-num"><x-ui.button size="sm" variant="tertiary" icon="pencil" data-table-edit>Edit</x-ui.button></td>
        </tr>
    </template>

    <template id="setup-waiter-chip">
        <span class="ub-setup-chip"><span data-field="name"></span><button type="button" class="ub-setup-chip__remove" data-unassign><x-ui.icon name="x" size="sm" /><span class="ub-visually-hidden" data-field="remove"></span></button></span>
    </template>

    <x-ui.modal id="setup-area-dialog" title="Area" size="sm">
        <form class="ub-stack" data-area-form novalidate>
            <x-ui.form-alert />
            <x-ui.input name="name" id="setup-area-name" label="Area name" :required="true" maxlength="80" hint="The name your staff use, for example Terrace, VIP lounge or Bar counter." />
            <x-ui.input type="number" name="sort_order" id="setup-area-sort" label="Order on the floor" min="0" max="999" hint="Lower numbers come first." />
            <x-ui.checkbox name="active" id="setup-area-active" label="Active (shown on the floor)" data-area-active />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Save area</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="setup-table-dialog" title="Table" size="sm">
        <form class="ub-stack" data-table-form novalidate>
            <x-ui.form-alert />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.input name="code" id="setup-table-code" label="Table name or number" :required="true" maxlength="20" hint="Up to 20 characters, for example T07, VIP 1 or Sofa. Shown in capitals." />
                <x-ui.input type="number" name="capacity" id="setup-table-capacity" label="Seats" :required="true" min="1" max="100" />
            </div>
            <x-ui.select name="area_id" id="setup-table-area" label="Area" :required="true" :options="[]" data-table-area />
            <x-ui.input name="floor_position" id="setup-table-position" label="Place (optional)" maxlength="40" hint="For example: by the window." />
            <x-ui.checkbox name="active" id="setup-table-active" label="Active (can be opened)" data-table-active />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Save table</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
