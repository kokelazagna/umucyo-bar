{{--
    F6 audit viewer (legacy users/audit): the organization's audit trail, newest first. Rows from
    GET audit-logs (action, user, dates, paged 50); the action list comes from GET audit-logs/actions
    and the user filter from GET users. Platform rows (organization_id NULL) are never shown here.
--}}
<x-layouts.app title="Audit log">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <x-ui.page-header title="Audit log" description="Sensitive operations of this organization: sign-ins, price and stock changes, discounts, cancellations, cash movements, payments and user changes." />

    <div class="ub-stack" data-ub-admin="audit">
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter audit entries">
            <div class="ub-field ub-filter-bar__search">
                <label for="audit-q" class="ub-field__label">Search</label>
                <input type="search" id="audit-q" name="q" class="ub-input" autocomplete="off" placeholder="Details, action, user or IP">
            </div>
            <x-ui.select name="action" id="audit-action" label="Action" :options="['' => 'Any action']" data-audit-actions />
            <x-ui.select name="user" id="audit-user" label="User" :options="['' => 'Any user']" data-audit-users />
            <x-ui.input type="date" name="from" id="audit-from" label="From" />
            <x-ui.input type="date" name="to" id="audit-to" label="To" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'audit'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Audit entries" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Time</x-ui.th>
                    <x-ui.th>User</x-ui.th>
                    <x-ui.th>Action</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Record</x-ui.th>
                    <x-ui.th>Details</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">IP address</x-ui.th>
                </x-slot:head>
                <tr><td colspan="6"><x-ui.skeleton :lines="4" label="Loading audit entries" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No audit entries found', 'No entry matches these filters.'], 'error' => 'Audit entries'])
            @include('partials.list-pager', ['label' => 'Audit entries pages'])
        </x-ui.card>
    </div>

    <template id="audit-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="time"></td>
            <td class="ub-cell-main"><span data-field="user"></span><span class="ub-muted ub-cell-sub" data-field="username"></span></td>
            <td><span class="ub-badge" data-slot="action"></span></td>
            <td class="ub-nowrap ub-hide-medium" data-field="record"></td>
            <td class="ub-admin__details" data-field="details"></td>
            <td class="ub-num ub-hide-narrow" data-field="ip"></td>
        </tr>
    </template>
</x-layouts.app>
