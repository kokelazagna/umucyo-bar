{{--
    D-102 My orders (WAITER_ROLE_PROPOSAL.md §2b) over GET tables/my-orders?from&to&waiter_id&page&per_page.
    The orders (rounds) the member started on table tabs in the period, each with its status and value,
    and two figures as the API sends them: the value of the orders sent, and the money paid on the tabs
    assigned to the member. The page computes nothing. A manager or the owner (`tables.manage`) may look
    at another member or everyone; the server decides.
--}}
@php
    $canPick = Gate::allows('tables.manage');
    $presets = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month'];
@endphp
<x-layouts.app title="My orders">
    <x-slot:head>@vite('resources/js/pages/my-orders.js')</x-slot:head>
    <x-ui.page-header title="My orders" description="The orders you sent from the tables, their status and the money they brought in.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="utensils-crossed" :href="route('web.tables.index')">Take an order</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-my-orders data-can-pick="{{ $canPick ? '1' : '0' }}">
        <section class="ub-card ub-period-bar" aria-labelledby="orders-period-title">
            <h2 class="ub-visually-hidden" id="orders-period-title">Period</h2>
            <div class="ub-chips" role="group" aria-label="Quick periods" data-orders-presets>
                @foreach ($presets as $key => $label)
                    <button type="button" class="ub-chip" data-preset="{{ $key }}" aria-pressed="false">{{ $label }}</button>
                @endforeach
            </div>
            <form class="ub-period-bar__dates" data-list-form aria-label="Choose dates" novalidate>
                @if ($canPick)
                    <div class="ub-field">
                        <label for="orders-waiter" class="ub-field__label">Whose orders</label>
                        <select id="orders-waiter" name="waiter_id" class="ub-select" data-orders-waiter>
                            <option value="">Mine</option>
                            <option value="0">Everyone</option>
                        </select>
                    </div>
                @endif
                <x-ui.input type="date" name="from" id="orders-from" label="From" />
                <x-ui.input type="date" name="to" id="orders-to" label="To" />
            </form>
        </section>
        <p class="ub-period-label" aria-live="polite"><x-ui.icon name="calendar" size="sm" /><span data-period-text>Loading…</span></p>

        <section aria-label="Summary" class="ub-report-figures ub-report-figures--four" data-orders-summary aria-busy="true">
            @foreach (['orders_sent' => 'Orders sent', 'preparing' => 'Being prepared', 'value_sent' => 'Value of orders sent', 'paid_on_tabs' => 'Paid on my tabs'] as $key => $label)
                <div class="ub-card ub-stat">
                    <p class="ub-stat__label" data-orders-label="{{ $key }}">{{ $label }}</p>
                    <p class="ub-stat__value ub-num" data-orders-figure="{{ $key }}">–</p>
                    <p class="ub-stat__trend ub-muted" data-orders-hint="{{ $key }}">{{ [
                        'orders_sent' => 'Rounds sent to the bill',
                        'preparing' => 'Rounds still being taken',
                        'value_sent' => 'Selling price of what you sent',
                        'paid_on_tabs' => 'Payments received on your tabs',
                    ][$key] }}</p>
                </div>
            @endforeach
        </section>

        <x-ui.card :flush="true">
            <div class="ub-report-toolbar">
                <p class="ub-muted" data-orders-rows></p>
                @include('partials.list-size', ['id' => 'orders'])
            </div>
            <x-ui.table caption="Orders in the period" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <th scope="col">Time</th>
                    <th scope="col">Table</th>
                    @if ($canPick)<th scope="col" data-orders-who-head hidden>Taken by</th>@endif
                    <th scope="col">Items</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="ub-num">Value</th>
                </x-slot:head>
                <tr><td><x-ui.skeleton :lines="3" label="Loading your orders" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No orders in this period', 'Orders you send from a table show here.'], 'error' => 'Your orders'])
            @include('partials.list-pager', ['label' => 'Order pages'])
        </x-ui.card>
    </div>

    <template id="order-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="time"></td>
            <td class="ub-nowrap"><a class="ub-link" data-field="table"></a></td>
            @if ($canPick)<td data-field="who" data-orders-who hidden></td>@endif
            <td class="ub-orders-items"><div data-field="items"></div><div class="ub-muted" data-field="voided" hidden></div></td>
            <td data-slot="status"></td>
            <td class="ub-num" data-field="value"></td>
        </tr>
    </template>
</x-layouts.app>
