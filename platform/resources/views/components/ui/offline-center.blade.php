@props(['shell'])
{{--
    F7 (D-132): connection and queue status of the signed-in shell, driven by resources/js/offline/index.js.
    The person, bar and role shown here only label what is saved on this device; the server decides again
    from its own session when the saved actions are sent. `data-pages`: the pages kept for this role
    (the same list as SAVED and TAB in resources/js/offline/sw.js).
--}}
@php($pages = [
    ...(Gate::allows('pos.sell') ? ['/pos'] : []),
    ...(Gate::allows('tables.order') ? ['/tables', '/tables/order', '/tables/tabs'] : []),
    ...(Gate::allows('expenses.manage') ? ['/expenses'] : []),
])
<x-ui.offline-bar hidden data-ub-offline
    data-user="{{ $shell['user']['id'] }}" data-user-name="{{ $shell['user']['full_name'] }}" data-org="{{ $shell['organization']['id'] }}"
    data-can-discard="{{ in_array($shell['role'], ['owner', 'manager'], true) ? '1' : '0' }}" data-pages="{{ json_encode($pages) }}">
    <span class="ub-row">
        <x-ui.button size="sm" variant="primary" href="{{ route('login') }}" data-ub-offline-login hidden>Sign in</x-ui.button>
        <x-ui.button size="sm" icon="refresh-cw" data-ub-offline-send hidden>Send now</x-ui.button>
        <x-ui.button size="sm" data-ub-open="ub-offline-items" data-ub-offline-review hidden>Review</x-ui.button>
    </span>
</x-ui.offline-bar>

<x-ui.modal id="ub-offline-items" title="Saved on this device" description="Nothing here is in the bar's records until it is sent.">
    <p class="ub-muted" data-ub-offline-none hidden>Nothing is waiting. Everything was sent.</p>
    <ul class="ub-queue" data-ub-offline-list></ul>
    <x-slot:footer><x-ui.button data-ub-close>Close</x-ui.button></x-slot:footer>
</x-ui.modal>

<template id="ub-offline-item">
    <li class="ub-queue__item">
        <div class="ub-row ub-row--between">
            <strong data-field="title"></strong>
            <span class="ub-badge" data-queue-badge></span>
        </div>
        <p data-field="summary"></p>
        <p class="ub-muted ub-num" data-field="made"></p>
        <p class="ub-queue__reason" data-field="reason"></p>
        <p class="ub-muted" data-field="hint"></p>
        <div class="ub-row" data-queue-actions>
            <x-ui.button size="sm" icon="refresh-cw" data-queue-retry hidden>Send again</x-ui.button>
            <x-ui.button size="sm" variant="danger-outline" icon="trash-2" data-queue-discard hidden>Discard</x-ui.button>
            <x-ui.button size="sm" variant="danger" data-queue-confirm hidden>Yes, discard it</x-ui.button>
        </div>
    </li>
</template>

<dialog id="ub-offline-signout" class="ub-modal ub-modal--sm" role="alertdialog" aria-labelledby="ub-offline-signout-title" aria-describedby="ub-offline-signout-text">
    <div class="ub-modal__header"><h2 id="ub-offline-signout-title" class="ub-card__title">Some work is not sent yet</h2></div>
    <div class="ub-modal__body"><p id="ub-offline-signout-text"></p></div>
    <div class="ub-modal__footer">
        <x-ui.button data-ub-signout-stay autofocus>Stay signed in</x-ui.button>
        <x-ui.button variant="primary" data-ub-signout-go>Sign out</x-ui.button>
    </div>
</dialog>
