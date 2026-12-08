{{--
    F4c cash page (legacy cash/index). The current session from GET cash/sessions/current: opening, cash
    in, cash out and expected cash as the server sums them (CashLedger), or the "no session" state with the
    suggested opening (the last counted close). Past sessions from GET cash/sessions (newest first).
    Opening: the shared dialog (POST cash/sessions). Deposits and withdrawals (manager) and the counted
    close: cash/partials/dialogs.
--}}
<x-layouts.app title="Cash sessions">
    <x-slot:head>@vite('resources/js/pages/cash.js')</x-slot:head>

    <x-ui.page-header title="Cash sessions" description="The cash drawer: what it opened with, what came in and went out, and the counted close.">
        <x-slot:actions>
            <x-ui.button icon="refresh-cw" data-cash-refresh>Refresh</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-cash data-can-move="{{ Gate::allows('cash.deposit_withdraw') ? '1' : '0' }}">
        <x-ui.error-state title="The cash session could not be loaded" text="Check the connection, then try again." data-cash-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-cash-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <x-ui.card class="ub-cash-current" data-cash-loading aria-busy="true">
            <x-ui.skeleton :lines="3" label="Loading the cash session" />
        </x-ui.card>

        <x-ui.card class="ub-cash-none" data-cash-none hidden>
            <x-ui.empty-state title="No cash session is open" text="Sales, cash debt payments and cash expenses need an open session. Count the drawer and open one to start the day.">
                <x-slot:actions>
                    <x-ui.button variant="primary" icon="wallet" data-ub-open="pos-open-session">Open cash session</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
            <p class="ub-muted ub-cash-none__hint" data-cash-suggested hidden></p>
        </x-ui.card>

        <section class="ub-card ub-cash-current" data-cash-current hidden aria-labelledby="cash-current-title">
            <header class="ub-cash-current__head">
                <div>
                    <h2 class="ub-card__title" id="cash-current-title">Current session <span class="ub-badge ub-badge--success">Open</span></h2>
                    <p class="ub-muted" data-cash-current-meta></p>
                </div>
                <div class="ub-cash-current__actions">
                    <x-ui.button icon="receipt" data-cash-current-link href="#">Movements</x-ui.button>
                    @can('cash.deposit_withdraw')
                        <x-ui.button icon="plus" data-ub-open="cash-deposit" data-cash-dialog>Deposit</x-ui.button>
                        <x-ui.button icon="minus" data-ub-open="cash-withdrawal" data-cash-dialog>Withdrawal</x-ui.button>
                    @endcan
                    <x-ui.button variant="primary" icon="lock-keyhole" data-ub-open="cash-close" data-cash-dialog>Close session</x-ui.button>
                </div>
            </header>
            <div class="ub-cash-figures" aria-label="Current session figures">
                @foreach (['opening' => 'Opening cash', 'total_in' => 'Cash in', 'total_out' => 'Cash out', 'expected' => 'Expected in the drawer'] as $key => $label)
                    <div class="ub-cash-figure @if ($key === 'expected') ub-cash-figure--key @endif">
                        <p class="ub-cash-figure__label">{{ $label }}</p>
                        <p class="ub-cash-figure__value ub-num" data-cash-sum="{{ $key }}"></p>
                    </div>
                @endforeach
            </div>
            <dl class="ub-cash-breakdown" data-cash-breakdown aria-label="Cash in and out by kind"></dl>
        </section>

        <div class="ub-stack" data-cash-history>
            <x-ui.card title="Sessions" description="Newest first. A closed session shows the counted cash and the difference from the expected cash." :flush="true">
                <form class="ub-filter-bar ub-filter-bar--form ub-filter-bar--inset" data-list-form aria-label="Sessions list">
                    <div class="ub-filter-bar__actions">
                        @include('partials.list-size', ['id' => 'cash-sessions'])
                    </div>
                </form>
                <x-ui.table caption="Cash sessions" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                    <x-slot:head>
                        <x-ui.th>Session</x-ui.th>
                        <x-ui.th class="ub-hide-medium">Opened by</x-ui.th>
                        <x-ui.th :numeric="true" class="ub-hide-narrow">Opening</x-ui.th>
                        <x-ui.th :numeric="true" class="ub-hide-narrow">Expected</x-ui.th>
                        <x-ui.th :numeric="true">Counted</x-ui.th>
                        <x-ui.th :numeric="true">Difference</x-ui.th>
                        <x-ui.th>Status</x-ui.th>
                        <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                    </x-slot:head>
                    <tr><td colspan="8"><x-ui.skeleton :lines="3" label="Loading sessions" /></td></tr>
                </x-ui.table>
                @include('partials.list-states', ['empty' => ['No cash sessions yet', 'Sessions appear here once the first one is opened.'], 'error' => 'Sessions'])
                @include('partials.list-pager', ['label' => 'Sessions pages'])
            </x-ui.card>
        </div>
    </div>

    <template id="cash-session-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="when"></span></td>
            <td class="ub-hide-medium" data-field="by"></td>
            <td class="ub-num ub-hide-narrow" data-field="opening"></td>
            <td class="ub-num ub-hide-narrow" data-field="expected"></td>
            <td class="ub-num" data-field="counted"></td>
            <td class="ub-num" data-slot="difference"></td>
            <td data-slot="status"></td>
            @include('partials.row-actions', ['actions' => ['view']])
        </tr>
    </template>

    @include('pos.partials.cash-session-dialog')
    @include('cash.partials.dialogs')
</x-layouts.app>
