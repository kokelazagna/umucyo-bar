{{--
    F4c cash session page (legacy cash/session). GET cash/sessions/{id}: the session, its summary (opening,
    cash in and out by kind, expected) and its movements, newest first, paginated. A closed session also
    shows the counted cash, the difference and the note. An open one offers deposit, withdrawal (manager)
    and the counted close (cash/partials/dialogs).
--}}
<x-layouts.app :title="'Cash session #'.$session->id">
    <x-slot:head>@vite('resources/js/pages/cash.js')</x-slot:head>

    <div class="ub-stack" data-ub-cash-session="{{ $session->id }}">
        <x-ui.breadcrumbs :items="['Cash sessions' => route('web.cash.index'), 'Session #'.$session->id => null]" />
        <x-ui.page-header :title="'Cash session #'.$session->id" description="Everything that went in and out of the drawer during this session.">
            <x-slot:actions>
                <span class="ub-badge ub-badge--neutral" data-session-status></span>
                @can('cash.deposit_withdraw')
                    <x-ui.button icon="plus" data-ub-open="cash-deposit" data-cash-dialog data-when-open hidden>Deposit</x-ui.button>
                    <x-ui.button icon="minus" data-ub-open="cash-withdrawal" data-cash-dialog data-when-open hidden>Withdrawal</x-ui.button>
                @endcan
                <x-ui.button variant="primary" icon="lock-keyhole" data-ub-open="cash-close" data-cash-dialog data-when-open hidden>Close session</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.error-state title="The cash session could not be loaded" text="Check the connection, then try again." data-session-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-session-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>
        <x-ui.alert variant="warning" data-session-variance hidden><span data-session-variance-text></span></x-ui.alert>

        <div class="ub-stack" data-session-body>
            <div class="ub-cash-figures ub-card" aria-label="Session figures">
                @foreach (['opening' => 'Opening cash', 'total_in' => 'Cash in', 'total_out' => 'Cash out', 'expected' => 'Expected in the drawer', 'counted' => 'Counted', 'variance' => 'Difference'] as $key => $label)
                    <div class="ub-cash-figure @if ($key === 'expected') ub-cash-figure--key @endif" @if (in_array($key, ['counted', 'variance'], true)) data-when-closed hidden @endif>
                        <p class="ub-cash-figure__label" @if ($key === 'variance') data-session-variance-label @endif>{{ $label }}</p>
                        <p class="ub-cash-figure__value ub-num" data-cash-sum="{{ $key }}"><span class="ub-skeleton ub-skeleton--value" aria-hidden="true"></span></p>
                    </div>
                @endforeach
            </div>

            <div class="ub-detail">
                <div class="ub-detail__main ub-stack" data-session-movements>
                    <x-ui.card title="Movements" description="Newest first. Sales, debt payments and deposits put cash in; expenses, supplier payments, withdrawals and refunds take it out." :flush="true">
                        <form class="ub-filter-bar ub-filter-bar--form ub-filter-bar--inset" data-list-form role="search" aria-label="Movements list">
                            <div class="ub-field ub-filter-bar__search">
                                <label for="cash-movements-q" class="ub-field__label">Search</label>
                                <input type="search" id="cash-movements-q" name="q" class="ub-input" autocomplete="off" placeholder="Description, kind or user">
                            </div>
                            <div class="ub-filter-bar__actions">
                                @include('partials.list-size', ['id' => 'cash-movements'])
                            </div>
                        </form>
                        <x-ui.table caption="Movements of this session" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                            <x-slot:head>
                                <x-ui.th>Time</x-ui.th>
                                <x-ui.th>Kind</x-ui.th>
                                <x-ui.th class="ub-hide-medium">Description</x-ui.th>
                                <x-ui.th class="ub-hide-medium">By</x-ui.th>
                                <x-ui.th :numeric="true">Amount</x-ui.th>
                            </x-slot:head>
                        </x-ui.table>
                        @include('partials.list-states', ['empty' => ['No movements yet', 'Cash sales, payments, expenses, deposits and withdrawals appear here.'], 'error' => 'Movements'])
                        @include('partials.list-pager', ['label' => 'Movements pages'])
                    </x-ui.card>
                </div>
                <div class="ub-detail__side ub-stack">
                    <x-ui.card title="Details">
                        <dl class="ub-kv" data-session-details>
                            <dt>Opened</dt><dd><span class="ub-num" data-field="opened"></span><span class="ub-muted ub-cell-sub" data-field="opened_by"></span></dd>
                            <dt data-when-closed hidden>Closed</dt><dd data-when-closed hidden><span class="ub-num" data-field="closed"></span><span class="ub-muted ub-cell-sub" data-field="closed_by"></span></dd>
                            <dt data-when-notes hidden>Note</dt><dd data-when-notes hidden data-field="notes"></dd>
                        </dl>
                    </x-ui.card>
                    <x-ui.card title="By kind">
                        <dl class="ub-cash-breakdown ub-cash-breakdown--side" data-cash-breakdown aria-label="Cash in and out by kind"></dl>
                    </x-ui.card>
                </div>
            </div>
        </div>
    </div>

    <template id="cash-movement-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="time"></td>
            <td class="ub-cell-main"><span data-field="kind"></span><span class="ub-muted ub-cell-sub ub-only-below-medium" data-field="sub"></span></td>
            <td class="ub-hide-medium" data-field="description"></td>
            <td class="ub-hide-medium" data-field="by"></td>
            <td class="ub-num ub-nowrap" data-slot="amount"></td>
        </tr>
    </template>

    @include('cash.partials.dialogs')
</x-layouts.app>
