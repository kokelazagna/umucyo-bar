{{--
    "No cash session" alert and the open-session dialog (resources/js/lib/cash-session.js). The status
    badge ([data-pos-session-badge]) sits in each page's header. Optional: $text for the alert.
--}}
<x-ui.alert variant="warning" title="No cash session is open" data-pos-no-session hidden>
    <p>{{ $text ?? 'Every sale is recorded in an open cash session. Open one with the cash in the drawer to start selling.' }}</p>
    <x-ui.button size="sm" variant="primary" icon="wallet" data-ub-open="pos-open-session">Open cash session</x-ui.button>
</x-ui.alert>
<x-ui.modal id="pos-open-session" title="Open cash session" description="Count the cash in the drawer before the first sale." size="sm">
    <form class="ub-stack" id="pos-open-session-form" data-ub-api="POST cash/sessions" data-ub-success="event" novalidate>
        <x-ui.form-alert />
        <x-ui.money-input name="opening_balance" id="pos-opening" label="Opening cash" :required="true" hint="The amount in the drawer now." />
        <div class="ub-form-actions">
            <x-ui.button data-ub-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="wallet">Open session</x-ui.button>
        </div>
    </form>
</x-ui.modal>
