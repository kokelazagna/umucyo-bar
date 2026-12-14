{{--
    D-108 step B: platform overview over GET platform/overview. Platform figures only (Q3): organizations,
    subscriptions, plans, members and sign-in dates; nothing from a bar's sales, stock or cash.
--}}
<x-layouts.platform title="Overview">
    <x-slot:head>@vite('resources/js/pages/platform-console.js')</x-slot:head>

    <x-ui.page-header title="Overview" description="How Umucyo Bar is doing as a business: organizations, subscriptions and activity.">
        <x-slot:actions>
            <x-ui.button icon="chart-column" href="{{ route('web.platform.reports') }}">Reports</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-overview>
        <form class="ub-card ub-platform-period" data-overview-period aria-label="Period for new organizations">
            <x-ui.date-range :from="now()->startOfMonth()->format('Y-m-d')" :to="now()->format('Y-m-d')" legend="Period (new organizations)" />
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

        <div class="ub-platform-grid">
            <x-ui.card title="Sign-ups by month" description="New organizations in the last 12 months.">
                <div data-overview-signups><x-ui.skeleton :lines="4" label="Loading the chart" /></div>
            </x-ui.card>
            <x-ui.card title="Subscriptions" description="Organizations by subscription status. The status does not block access; only Suspend does." :flush="true">
                <x-ui.table caption="Organizations by subscription status" :caption-hidden="true" class="ub-table--dense" body="data-overview-subs">
                    <x-slot:head><x-ui.th>Status</x-ui.th><x-ui.th :numeric="true">Organizations</x-ui.th></x-slot:head>
                    <tr><td colspan="2"><x-ui.skeleton :lines="3" label="Loading" /></td></tr>
                </x-ui.table>
            </x-ui.card>
            <x-ui.card title="Plans" description="Organizations on each plan." :flush="true">
                <x-ui.table caption="Organizations by plan" :caption-hidden="true" class="ub-table--dense" body="data-overview-plans">
                    <x-slot:head><x-ui.th>Plan</x-ui.th><x-ui.th :numeric="true">Organizations</x-ui.th></x-slot:head>
                    <tr><td colspan="2"><x-ui.skeleton :lines="3" label="Loading" /></td></tr>
                </x-ui.table>
                <p class="ub-muted ub-dash__note ub-platform-note" data-overview-limit></p>
            </x-ui.card>
        </div>
    </div>
</x-layouts.platform>
