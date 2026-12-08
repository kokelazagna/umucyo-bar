{{--
    "No cash session" alert and the open-session dialog (resources/js/lib/cash-session.js). The status
    badge ([data-pos-session-badge]) sits in each page's header. Optional: $text for the alert.
--}}
<x-ui.alert variant="warning" title="No cash session is open" data-pos-no-session hidden>
    <p>{{ $text ?? 'Every sale is recorded in an open cash session. Open one with the cash in the drawer to start selling.' }}</p>
    <x-ui.button size="sm" variant="primary" icon="wallet" data-ub-open="pos-open-session">Open cash session</x-ui.button>
</x-ui.alert>
@include('pos.partials.cash-session-dialog')
