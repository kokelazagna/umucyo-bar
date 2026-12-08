{{--
    Actions cell of a list row (F4a follow-up, 2026-12-08): icon buttons with a tooltip and an accessible
    name that the page script completes with the record's name (lib/list-page.js rowActions()).
    $actions: any of 'view' (link, or a button with $viewButton), 'edit' (link), 'toggle' (deactivate /
    activate through the list's confirmation; records are never deleted, CLAUDE.md §9), plus $extra (slot HTML).
--}}
@php($actions = $actions ?? ['view', 'edit', 'toggle'])
<td class="ub-table__actions">
    <div class="ub-row-actions">
        @if (in_array('view', $actions, true))
            @if ($viewButton ?? false)
                <x-ui.button size="sm" variant="tertiary" icon="eye" label="View" class="ub-row-action" data-row-view />
            @else
                <x-ui.button size="sm" variant="tertiary" icon="eye" label="View" href="#" class="ub-row-action" data-row-view />
            @endif
        @endif
        {!! $extra ?? '' !!}
        @if (in_array('edit', $actions, true))
            <x-ui.button size="sm" variant="tertiary" icon="pencil" label="Edit" href="#" class="ub-row-action" data-row-edit />
        @endif
        @if (in_array('toggle', $actions, true))
            <x-ui.button size="sm" variant="tertiary" icon="ban" label="Deactivate" class="ub-row-action" data-row-toggle />
        @endif
    </div>
</td>
