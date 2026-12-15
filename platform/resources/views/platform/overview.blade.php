{{--
    D-108 step B: platform overview over GET platform/overview. Platform figures only (Q3): organizations,
    subscriptions, plans, members and sign-in dates; nothing from a bar's sales, stock or cash.
    The billing figures come from the billing records (GET platform/invoices, D-115).
--}}
<x-layouts.platform title="Overview">
    <x-slot:head>@vite(['resources/js/pages/platform-console.js', 'resources/js/pages/platform-billing.js'])</x-slot:head>

    <x-ui.page-header title="Overview" description="How Umucyo Bar is doing as a business: organizations, subscriptions and activity.">
        <x-slot:actions>
            <x-ui.button icon="chart-column" href="{{ route('web.platform.reports') }}">Reports</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-overview>
        <form class="ub-card ub-platform-period" data-overview-period aria-label="Period for the figures">
            <x-ui.date-range :from="now()->startOfMonth()->format('Y-m-d')" :to="now()->format('Y-m-d')" legend="Period (new organizations, invoiced, collected)" />
        </form>

        <x-ui.error-state title="The overview could not be loaded" text="Check the connection, then try again." data-overview-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-overview-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-platform-stats" data-overview-body aria-busy="true">
            @foreach ([
                'active' => ['Active organizations', 'building-2'],
                'new' => ['New in the period', 'plus'],
                'members' => ['Active users', 'users'],
                'trials' => ['Trials ending soon', 'calendar'],
                'past_due' => ['Past due', 'circle-alert'],
                'inactive' => ['No sign-in for 14 days', 'wifi-off'],
            ] as $key => [$label, $icon])
                <div class="ub-card ub-floor-stat">
                    <span class="ub-floor-stat__icon"><x-ui.icon :name="$icon" /></span>
                    <div>
                        <p class="ub-floor-stat__label">{{ $label }}</p>
                        <p class="ub-floor-stat__value ub-num" data-overview-stat="{{ $key }}"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                        <p class="ub-muted ub-platform-stats__note" data-overview-note="{{ $key }}"></p>
                    </div>
                </div>
            @endforeach
        </div>

        <section class="ub-stack" data-overview-billing aria-label="Billing">
            <h2 class="ub-card__title">Billing</h2>
            @include('platform.partials.billing-figures')
        </section>

        <div class="ub-platform-grid ub-platform-grid--2">
            <x-ui.card title="New organizations by month" description="Organizations created in the last 12 months.">
                <div data-overview-signups><x-ui.skeleton :lines="4" label="Loading the chart" /></div>
            </x-ui.card>
            <x-ui.card title="Users added by month" description="Staff accounts added to organizations in the last 12 months.">
                <div data-overview-users><x-ui.skeleton :lines="4" label="Loading the chart" /></div>
            </x-ui.card>
        </div>

        <div class="ub-platform-grid ub-platform-grid--3">
            <x-ui.card title="Subscriptions" description="Organizations by subscription status. Only Suspend blocks access.">
                <div data-overview-subs><x-ui.skeleton :lines="3" label="Loading" /></div>
            </x-ui.card>
            <x-ui.card title="Plans" description="Organizations on each plan.">
                <div data-overview-plans><x-ui.skeleton :lines="3" label="Loading" /></div>
                <p class="ub-muted ub-platform-stats__note" data-overview-limit></p>
            </x-ui.card>
            <x-ui.card title="Activity" description="Active organizations by their staff's last sign-in.">
                <div data-overview-activity><x-ui.skeleton :lines="3" label="Loading" /></div>
            </x-ui.card>
        </div>

        <div class="ub-platform-grid ub-platform-grid--wide">
            <x-ui.card title="Largest organizations" description="Active users in the ten largest active organizations.">
                <div data-overview-largest><x-ui.skeleton :lines="4" label="Loading the chart" /></div>
            </x-ui.card>
            <x-ui.card title="Users by role" description="Active users on the platform by role.">
                <div data-overview-roles><x-ui.skeleton :lines="3" label="Loading" /></div>
            </x-ui.card>
        </div>

        <div class="ub-platform-grid ub-platform-grid--2">
            <x-ui.card title="Coming up" description="Trials and paid periods ending in the next 30 days." :flush="true">
                <x-ui.table caption="Trials and paid periods ending soon" :caption-hidden="true" class="ub-table--dense" body="data-overview-upcoming">
                    <x-slot:head><x-ui.th>Organization</x-ui.th><x-ui.th>Subscription</x-ui.th><x-ui.th>Ends</x-ui.th></x-slot:head>
                    <tr><td colspan="3"><x-ui.skeleton :lines="3" label="Loading" /></td></tr>
                </x-ui.table>
            </x-ui.card>
            <x-ui.card title="Newest organizations" description="The five most recent sign-ups." :flush="true">
                <x-ui.table caption="Newest organizations" :caption-hidden="true" class="ub-table--dense" body="data-overview-recent">
                    <x-slot:head><x-ui.th>Organization</x-ui.th><x-ui.th>Plan</x-ui.th><x-ui.th :numeric="true">Users</x-ui.th><x-ui.th>Created</x-ui.th></x-slot:head>
                    <tr><td colspan="4"><x-ui.skeleton :lines="3" label="Loading" /></td></tr>
                </x-ui.table>
            </x-ui.card>
        </div>
    </div>
</x-layouts.platform>
