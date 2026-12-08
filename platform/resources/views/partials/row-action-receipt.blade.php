{{-- Print action of a list row: the sale receipt or the purchase invoice ($label). The page script sets the link. --}}
<x-ui.button size="sm" variant="tertiary" icon="printer" :label="$label ?? 'Receipt'" href="#" class="ub-row-action" data-row-receipt />
