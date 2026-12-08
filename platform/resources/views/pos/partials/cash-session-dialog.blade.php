{{--
    The "Open cash session" dialog (POST cash/sessions), shared by the POS, the table tab (through
    cash-session.blade.php) and the dashboard. The form answers through data-ub-success="event".
--}}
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
