{{--
    Bulk actions of a list page (resources/js/lib/list-page.js, F4a). The owner asked for bulk delete
    (2026-12-08); records are never deleted (CLAUDE.md §9), so lists offer bulk deactivate and activate
    over the accepted toggle endpoint, one record after the other, after a confirmation.
    $noun = [singular, plural]. At most 25 records per action (the API limit of 60 requests a minute).
--}}
<div class="ub-bulk-bar" role="region" aria-label="Selected {{ $noun[1] }}" data-list-bulk hidden>
    <span class="ub-bulk-bar__count" data-list-bulk-count aria-live="polite"></span>
    <div class="ub-bulk-bar__actions">
        <x-ui.button size="sm" icon="ban" data-list-bulk-action="deactivate">Deactivate</x-ui.button>
        <x-ui.button size="sm" icon="check" data-list-bulk-action="activate">Activate</x-ui.button>
        <x-ui.button size="sm" variant="tertiary" data-list-bulk-clear>Clear selection</x-ui.button>
    </div>
</div>
<x-ui.modal id="list-bulk-confirm" title="Deactivate" size="sm">
    <form class="ub-stack" data-list-bulk-form novalidate>
        <p data-list-bulk-text></p>
        <p class="ub-muted" data-list-bulk-progress aria-live="polite" hidden></p>
        <div class="ub-form-actions">
            <x-ui.button data-ub-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" data-list-bulk-submit>Deactivate</x-ui.button>
        </div>
    </form>
</x-ui.modal>
