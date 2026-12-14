{{--
    D-108 step B: platform reports over GET platform/reports/organizations (view all | due | signups), with
    a CSV download of the same rows. Platform figures only (Q3).
--}}
<x-layouts.platform title="Reports">
    <x-slot:head>@vite('resources/js/pages/platform-console.js')</x-slot:head>

    <x-ui.page-header title="Reports" description="Every organization with its plan, subscription, users and last sign-in." />

    <div class="ub-stack" data-platform-reports>
        <form class="ub-card ub-platform-filters" data-report-form aria-label="Report filters">
            <x-ui.select name="view" id="report-view" label="Report" :options="['all' => 'All organizations', 'due' => 'Subscriptions due (past due, or ending within 14 days)', 'signups' => 'Sign-ups in a period', 'inactive' => 'No staff sign-in for 14 days', 'near_limit' => 'Near the user limit (80 % or more)']" />
            <div class="ub-field">
                <label for="report-q" class="ub-field__label">Search</label>
                <input type="search" id="report-q" name="q" class="ub-input" autocomplete="off" placeholder="Name or short name" maxlength="100">
            </div>
            <div data-report-period hidden>
                <x-ui.date-range :from="now()->startOfMonth()->format('Y-m-d')" :to="now()->format('Y-m-d')" legend="Created between" />
            </div>
            <div class="ub-platform-filters__actions">
                <x-ui.button icon="download" href="#" data-report-csv>Download CSV</x-ui.button>
            </div>
        </form>

        <div class="ub-platform-summary" data-report-summary aria-live="polite">
            @foreach (['organizations' => 'Organizations', 'members' => 'Active users', 'average_members' => 'Users per organization', 'on_plan' => 'On a plan', 'suspended' => 'Suspended'] as $key => $label)
                <div class="ub-card ub-floor-stat">
                    <div>
                        <p class="ub-floor-stat__label">{{ $label }}</p>
                        <p class="ub-floor-stat__value ub-num" data-summary="{{ $key }}">–</p>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="ub-platform-grid ub-platform-grid--wide">
            <x-ui.card title="Users per organization" description="Active users in this report's organizations, the largest ten.">
                <div data-report-users><x-ui.skeleton :lines="4" label="Loading the chart" /></div>
            </x-ui.card>
            <x-ui.card title="Subscriptions" description="This report's organizations by subscription status.">
                <div data-report-subs><x-ui.skeleton :lines="3" label="Loading" /></div>
            </x-ui.card>
        </div>

        <x-ui.card :flush="true">
            <x-slot:actions><span class="ub-muted" data-report-count aria-live="polite"></span></x-slot:actions>
            <x-ui.table caption="Organizations report" :caption-hidden="true" class="ub-table--dense" body="data-report-body">
                <x-slot:head>
                    <x-ui.th>Organization</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th>Plan</x-ui.th>
                    <x-ui.th>Subscription</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Ends</x-ui.th>
                    <x-ui.th :numeric="true">Users</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Last sign-in</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Created</x-ui.th>
                </x-slot:head>
                <tr><td colspan="8"><x-ui.skeleton :lines="4" label="Loading the report" /></td></tr>
            </x-ui.table>
            <x-ui.empty-state title="No organization in this report" text="Change the report, the search or the period." variant="no-results" data-report-empty hidden />
            <x-ui.error-state title="The report could not be loaded" text="Check the connection, then try again." data-report-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-report-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        </x-ui.card>
    </div>

    <template id="report-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="slug"></span></td>
            <td data-slot="status"></td>
            <td data-field="plan"></td>
            <td data-slot="subscription"></td>
            <td class="ub-hide-narrow ub-nowrap" data-field="ends"></td>
            <td class="ub-num ub-nowrap" data-field="users"></td>
            <td class="ub-hide-medium ub-nowrap" data-field="last"></td>
            <td class="ub-hide-medium ub-nowrap" data-field="created"></td>
        </tr>
    </template>
</x-layouts.platform>
