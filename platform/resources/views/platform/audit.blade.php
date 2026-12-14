{{--
    D-108 step A: platform audit log (B11, GET platform/audit-logs): platform events only (organization_id
    NULL), newest first, paged by the server. Events recorded inside an organization (created, suspended,
    plan changed) are written to that organization's own log; scope=all (D-108 step B) adds them here.
--}}
<x-layouts.platform title="Audit log">
    <x-slot:head>@vite('resources/js/pages/platform-console.js')</x-slot:head>

    <x-ui.page-header title="Audit log" description="Platform events and the platform team's actions on organizations, newest first." />

    <div class="ub-stack" data-platform-audit>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form aria-label="Audit log settings">
            <div class="ub-filter-bar__actions">@include('partials.list-size', ['id' => 'audit'])</div>
        </form>
        <x-ui.card :flush="true">
            <x-ui.table caption="Platform audit log" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>When</x-ui.th>
                    <x-ui.th>Event</x-ui.th>
                    <x-ui.th>Organization</x-ui.th>
                    <x-ui.th>Details</x-ui.th>
                    <x-ui.th class="ub-hide-medium">IP address</x-ui.th>
                </x-slot:head>
                <tr><td colspan="5"><x-ui.skeleton :lines="4" label="Loading the audit log" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No platform events yet', 'Events appear here as they happen.'], 'error' => 'The audit log'])
            @include('partials.list-pager', ['label' => 'Audit log pages'])
        </x-ui.card>
    </div>

    <template id="audit-row">
        <tr>
            <td class="ub-nowrap" data-field="when"></td>
            <td><span class="ub-badge ub-badge--neutral" data-field="action"></span></td>
            <td data-field="organization"></td>
            <td class="ub-audit-details" data-field="details"></td>
            <td class="ub-hide-medium ub-num ub-muted" data-field="ip"></td>
        </tr>
    </template>
</x-layouts.platform>
