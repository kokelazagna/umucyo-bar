{{--
    F2b table tab (D-067/D-068). Products are added to a draft round (nothing billed, no stock
    taken), "Serve round" bills it and takes stock once, payments may be partial and split, and the
    tab closes when the bill is fully paid or the rest goes on a debtor's account (D-071). Every
    write answers the whole tab, which this page re-renders. Manager actions (void, transfer,
    merge) need a reason. Abilities only decide what is shown; the API checks every call.
    D-102: a waiter (`tables.order` without `tables.serve`) takes orders only. The cash session,
    the payment panel and closing are not on the page; "Serve round" reads "Send order".
--}}
@php
    $canDiscount = Gate::allows('sales.discount');
    $canCustomers = Gate::allows('customers.manage');
    $canManage = Gate::allows('tables.manage');
    $canSettle = Gate::allows('tables.serve');
@endphp
@php($code = \App\Models\BarTable::query()->whereKey($tab->table_id)->value('code'))
<x-layouts.app :title="$code ? 'Table '.$code : 'Tab '.$tab->id" :wide="true">
    <x-slot:head>@vite('resources/js/pages/tables.js')</x-slot:head>

    <div class="ub-pos-page ub-pos-page--tab" data-ub-tab="{{ $tab->id }}" data-ub-offline-ready="{{ $canSettle ? 'Orders and payments' : 'Orders' }}" data-can-discount="{{ $canDiscount ? '1' : '0' }}" data-can-manage="{{ $canManage ? '1' : '0' }}" data-can-settle="{{ $canSettle ? '1' : '0' }}">
        <x-ui.breadcrumbs :items="['Tables and tabs' => route('web.tables.index'), 'Tab' => null]" />
        <header class="ub-pos-bar">
            <h1 class="ub-pos-bar__title">Table <span data-tab-code>…</span></h1>
            <div class="ub-pos-bar__status">
                <span class="ub-badge" data-tab-status><span data-tab-status-text>Loading…</span></span>
                @if ($canSettle)
                    <span class="ub-badge" data-pos-session-badge><span class="ub-badge__dot" aria-hidden="true"></span><span data-pos-session-text>Checking cash session…</span></span>
                @endif
                <span class="ub-badge ub-badge--danger" data-pos-offline-badge hidden><x-ui.icon name="wifi-off" size="sm" /> Offline</span>
            </div>
            <div class="ub-row">
                @if ($canManage)
                    <x-ui.button size="sm" icon="arrow-right-left" data-ub-open="tab-transfer" data-tab-manage>Move to table</x-ui.button>
                    <x-ui.button size="sm" icon="merge" data-ub-open="tab-merge" data-tab-manage>Merge a tab</x-ui.button>
                    <x-ui.button size="sm" icon="user-cog" data-ub-open="tab-waiter" data-tab-manage>Change waiter</x-ui.button>
                @endif
                <x-ui.button size="sm" variant="tertiary" icon="refresh-cw" data-tab-refresh>Refresh</x-ui.button>
            </div>
        </header>
        <p class="ub-muted" data-tab-meta></p>

        @if ($canSettle)
            @include('pos.partials.cash-session', ['text' => 'Cash payments are recorded in an open cash session. Open one with the cash in the drawer, or take a non-cash payment.'])
        @endif
        <x-ui.alert variant="warning" title="You are offline" :live="true" data-pos-offline hidden>
            @if ($canSettle)
                You can keep taking orders, and payments by cash or Mobile Money. They are saved on this device and sent when the connection is back. {{ $canManage ? 'Credit, card, bank, void, move and merge' : 'Credit, card and bank' }} need the connection.
            @else
                You can keep taking orders. They are saved on this device and sent when the connection is back.
            @endif
        </x-ui.alert>
        <x-ui.alert variant="info" title="Part of this tab is not sent yet" data-tab-waiting hidden>
            Orders or payments of this tab wait on this device. The figures below count them; the server checks them when they arrive.
        </x-ui.alert>
        <x-ui.alert variant="warning" title="This bill changed on another device" data-tab-stale hidden>
            The amounts are the last ones this device received, but not every line of the bill is shown.
        </x-ui.alert>
        <x-ui.alert variant="info" title="This tab is closed" data-tab-closed hidden>
            <p data-tab-closed-text>It cannot be changed any more.</p>
            <div class="ub-row">
                <x-ui.button size="sm" variant="primary" icon="utensils-crossed" :href="route('web.tables.index')">Back to tables</x-ui.button>
                <x-ui.button size="sm" icon="receipt" href="#" data-tab-closed-receipt hidden>View the sale</x-ui.button>
            </div>
        </x-ui.alert>
        <x-ui.error-state title="This tab could not be loaded" text="Check the connection, then try again." data-tab-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-tab-refresh>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-pos" data-tab-body>
            @include('pos.partials.catalogue')

            <aside class="ub-order" aria-labelledby="tab-order-title" data-pos-order data-tab-panel>
                {{-- Draft round: nothing billed and no stock taken until it is served. --}}
                <div class="ub-order__head">
                    <h2 id="tab-order-title" class="ub-order__title">New round <span class="ub-badge ub-num" data-tab-draft-count>0</span></h2>
                    <x-ui.button variant="tertiary" size="sm" icon="trash-2" data-tab-clear disabled>Clear round</x-ui.button>
                </div>
                <ul class="ub-order__lines" data-tab-drafts aria-label="Items in the new round"></ul>
                <p class="ub-order__empty" data-tab-drafts-empty>{{ $canSettle ? 'Tap products to start a round. Nothing is billed or taken from stock until the round is served.' : 'Tap products to take the order. Nothing is billed until you send it.' }}</p>
                <div class="ub-order__section">
                    <x-ui.button :variant="$canSettle ? 'secondary' : 'primary'" size="lg" :block="true" icon="concierge-bell" data-tab-serve disabled>{{ $canSettle ? 'Serve round' : 'Send order' }}</x-ui.button>
                </div>

                {{-- The bill: served rounds. --}}
                <div class="ub-order__section">
                    <div class="ub-row ub-row--between">
                        <h3 class="ub-order__subtitle">Bill <span class="ub-muted ub-num" data-tab-receipt></span></h3>
                        <span class="ub-muted ub-num" data-tab-rounds></span>
                    </div>
                    <ul class="ub-bill" data-tab-bill aria-label="Served items"></ul>
                    <p class="ub-muted" data-tab-bill-empty>Nothing served yet.</p>
                </div>

                @if ($canDiscount)
                    <div class="ub-order__section" data-tab-discount-section hidden>
                        <x-ui.money-input name="tab_discount" id="tab-discount" label="Discount" hint="Manager only. Applies to the whole bill when you record the payment." data-tab-discount />
                    </div>
                @endif

                <dl class="ub-order__totals" data-tab-totals hidden>
                    <div><dt>Subtotal</dt><dd data-tab-subtotal>0 RWF</dd></div>
                    <div data-tab-discount-row hidden><dt>Discount</dt><dd data-tab-discount-total>0 RWF</dd></div>
                    <div><dt>Total</dt><dd data-tab-total>0 RWF</dd></div>
                    <div data-tab-paid-row hidden><dt>Already paid</dt><dd data-tab-paid>0 RWF</dd></div>
                    <div class="ub-order__grand"><dt>Due now</dt><dd data-tab-due>0 RWF</dd></div>
                </dl>

                @if ($canSettle)
                    <div data-tab-settle hidden>
                        @include('pos.partials.payment')
                    </div>

                    <div class="ub-order__pay">
                        <x-ui.form-alert />
                        <x-ui.button variant="primary" size="xl" :block="true" icon="banknote" data-tab-pay disabled>Record payment</x-ui.button>
                        <x-ui.button variant="tertiary" :block="true" icon="circle-x" data-ub-open="tab-close" data-tab-close-open hidden>Close empty tab</x-ui.button>
                    </div>
                @else
                    <div class="ub-order__pay">
                        <p class="ub-muted" data-tab-waiter-note>The cashier takes the payment and closes the tab.</p>
                    </div>
                @endif
            </aside>
        </div>
    </div>

    <template id="tab-draft">
        <li class="ub-order-line">
            <div class="ub-order-line__text">
                <span class="ub-order-line__name" data-field="name"></span>
                <span class="ub-order-line__meta ub-num" data-field="meta"></span>
            </div>
            <div class="ub-stepper ub-stepper--compact">
                <button type="button" class="ub-stepper__btn" data-tab-step="-1"><x-ui.icon name="minus" size="sm" /><span class="ub-visually-hidden" data-field="dec"></span></button>
                <label class="ub-visually-hidden" data-tab-qty-label></label>
                <input type="number" inputmode="numeric" min="1" max="100000" step="1" class="ub-input" data-tab-qty>
                <button type="button" class="ub-stepper__btn" data-tab-step="1"><x-ui.icon name="plus" size="sm" /><span class="ub-visually-hidden" data-field="inc"></span></button>
            </div>
            <span class="ub-order-line__total ub-num" data-field="total"></span>
            <button type="button" class="ub-btn ub-btn--tertiary ub-btn--sm ub-btn--icon" data-tab-remove><x-ui.icon name="x" size="sm" /><span class="ub-visually-hidden" data-field="remove"></span></button>
        </li>
    </template>
    <template id="tab-served">
        <li class="ub-bill__line">
            <div class="ub-order-line__text">
                <span class="ub-order-line__name" data-field="name"></span>
                <span class="ub-order-line__meta ub-num" data-field="meta"></span>
            </div>
            <span class="ub-order-line__total ub-num" data-field="total"></span>
            @if ($canManage)
                <button type="button" class="ub-btn ub-btn--tertiary ub-btn--sm" data-tab-void><x-ui.icon name="ban" size="sm" /><span>Void</span><span class="ub-visually-hidden" data-field="void"></span></button>
            @endif
        </li>
    </template>
    @include('pos.partials.templates')

    {{-- F7b: a payment taken without the connection. --}}
    <x-ui.modal id="tab-kept" title="Payment saved on this device" size="sm" role="dialog">
        <div class="ub-stack">
            <p class="ub-done"><x-ui.icon name="cloud-upload" size="lg" /><span>The payment is sent when the connection is back. Print the receipt then, from Sales.</span></p>
            <dl class="ub-kv ub-num"><dt>Received</dt><dd data-tab-kept="paid"></dd><dt>Still due</dt><dd data-tab-kept="due"></dd></dl>
        </div>
        <x-slot:footer>
            <x-ui.button data-ub-close>Back to the tab</x-ui.button>
            <x-ui.button variant="primary" icon="utensils-crossed" :href="route('web.tables.index')">Back to tables</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal id="tab-done" title="Payment recorded" size="sm" role="dialog">
        <div class="ub-stack">
            <p class="ub-done"><x-ui.icon name="circle-check" size="lg" /><span data-tab-done-text></span></p>
            <dl class="ub-kv ub-num">
                <dt>Receipt</dt><dd data-tab-done="receipt_no"></dd>
                <dt>Total</dt><dd data-tab-done="total"></dd>
                <dt>Paid</dt><dd data-tab-done="paid"></dd>
                <dt data-tab-done-credit>On credit</dt><dd data-tab-done-credit data-tab-done="credit"></dd>
                <dt data-tab-done-open>Still due</dt><dd data-tab-done-open data-tab-done="outstanding"></dd>
            </dl>
        </div>
        <x-slot:footer>
            <x-ui.button icon="printer" href="#" data-tab-done-print target="_blank" rel="noopener">Print receipt</x-ui.button>
            <x-ui.button variant="primary" icon="utensils-crossed" :href="route('web.tables.index')" data-tab-done-floor>Back to tables</x-ui.button>
            <x-ui.button variant="primary" data-ub-close data-tab-done-stay>Back to the tab</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal id="tab-close" title="Close this tab?" size="sm">
        <form class="ub-stack" data-ub-api="POST table-sessions/{{ $tab->id }}/close" data-ub-success="event" data-tab-form novalidate>
            <p>Nothing was served on this table, so there is nothing to pay. The table becomes free.</p>
            <x-ui.form-alert />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Keep it open</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="circle-x">Close tab</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    @if ($canManage)
        <x-ui.modal id="tab-void" title="Void a served item" size="sm">
            <form class="ub-stack" data-ub-api="POST table-sessions/{{ $tab->id }}/void" data-ub-success="event" data-tab-form novalidate>
                <p data-tab-void-text></p>
                <p class="ub-muted">The item comes off the bill and its stock goes back. The void is kept in the history.</p>
                <input type="hidden" name="sale_item_id" data-tab-void-item>
                <x-ui.form-alert />
                <x-ui.textarea name="reason" id="tab-void-reason" label="Reason" :required="true" :rows="2" />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="danger" icon="ban">Void item</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        <x-ui.modal id="tab-transfer" title="Move this tab to another table" size="sm">
            <form class="ub-stack" data-ub-api="POST table-sessions/{{ $tab->id }}/transfer" data-ub-success="event" data-tab-form novalidate>
                <x-ui.form-alert />
                <x-ui.select name="target_table_id" id="tab-transfer-table" label="Free table" :required="true" :options="[]" data-tab-free-tables />
                <x-ui.textarea name="reason" id="tab-transfer-reason" label="Reason" :required="true" :rows="2" />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="arrow-right-left">Move tab</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        <x-ui.modal id="tab-merge" title="Merge another tab into this one" size="sm">
            <form class="ub-stack" data-ub-api="POST table-sessions/{{ $tab->id }}/merge" data-ub-success="event" data-tab-form novalidate>
                <p class="ub-muted">Its served items, rounds and payments move here and its table becomes free.</p>
                <x-ui.form-alert />
                <x-ui.select name="source_session_id" id="tab-merge-source" label="Tab to merge" :required="true" :options="[]" data-tab-other-tabs />
                <x-ui.textarea name="reason" id="tab-merge-reason" label="Reason" :required="true" :rows="2" />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="merge">Merge</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- D-105: the manager changes the waiter of an open tab (for instance when a waiter leaves an area). --}}
        <x-ui.modal id="tab-waiter" title="Change the waiter of this tab" size="sm">
            <form class="ub-stack" data-ub-api="PUT table-sessions/{{ $tab->id }}/waiter" data-ub-success="event" data-tab-form novalidate>
                <p class="ub-muted">The new waiter sees this tab and its later orders count for them.</p>
                <x-ui.form-alert />
                <x-ui.select name="waiter_id" id="tab-waiter-select" label="Waiter" :options="[]" data-tab-waiters />
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="check">Save waiter</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app>
