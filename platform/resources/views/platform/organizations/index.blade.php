{{--
    F6b platform organizations (2026-12-10): every organization on Umucyo Bar, over the accepted B11
    API (GET platform/organizations), for SUPER_ADMIN only. Search and the status filter run in the
    page (lib/list-page.js, local mode) because the platform API pages but does not search. Suspending
    keeps every record (CLAUDE.md §9): it only stops the organization from signing in.
--}}
<x-layouts.platform title="Organizations">
    <x-slot:head>@vite('resources/js/pages/platform.js')</x-slot:head>

    <x-ui.page-header title="Organizations" description="The businesses that run on Umucyo Bar, with their status and active members." />

    <div class="ub-stack" data-platform-organizations>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter organizations">
            <div class="ub-field ub-filter-bar__search">
                <label for="organizations-q" class="ub-field__label">Search</label>
                <input type="search" id="organizations-q" name="q" class="ub-input" autocomplete="off" placeholder="Name or short name" data-list-local>
            </div>
            <x-ui.select name="status" id="organizations-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'suspended' => 'Suspended']" data-list-local />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'organizations'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Organizations" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Organization</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Members</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Created</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="5"><x-ui.skeleton :lines="4" label="Loading organizations" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No organizations found', 'No organization matches these filters.'], 'error' => 'Organizations'])
            @include('partials.list-pager', ['label' => 'Organizations pages'])
        </x-ui.card>
    </div>

    <template id="organization-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="slug"></span></td>
            <td data-slot="status"></td>
            <td class="ub-num ub-hide-narrow" data-field="members"></td>
            <td class="ub-hide-medium" data-field="created"></td>
            <td class="ub-table__actions">
                <div class="ub-row-actions">
                    <x-ui.button size="sm" variant="tertiary" icon="eye" label="View" href="#" class="ub-row-action" data-row-view />
                    <x-ui.button size="sm" variant="tertiary" icon="ban" label="Suspend" class="ub-row-action" data-row-toggle />
                </div>
            </td>
        </tr>
    </template>

    <x-ui.modal id="organization-toggle" title="Suspend organization" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/organizations/0/suspend" data-ub-success="event" data-organization-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-organization-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" data-organization-toggle-submit>Suspend</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.platform>
