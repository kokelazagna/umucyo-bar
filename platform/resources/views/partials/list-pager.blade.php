{{--
    Pager of a list page (resources/js/lib/list-page.js): the footer of the table's card. Left: what is
    shown ("Showing 1–25 of 135 sales"); right, at the bottom end: previous, the page numbers (with
    gaps on long lists) and next. Rows per page is above the table (partials/list-size).
    $label names the list, e.g. "Products pages".
--}}
<nav class="ub-pager ub-pager--list" aria-label="{{ $label }}" data-list-pager hidden>
    <p class="ub-pager__summary ub-num" data-list-page aria-live="polite"></p>
    <div class="ub-pager__nav">
        <x-ui.button size="sm" variant="tertiary" icon="chevron-left" label="Previous page" data-list-prev />
        <ol class="ub-pager__pages" data-list-pages></ol>
        <x-ui.button size="sm" variant="tertiary" icon="chevron-right" label="Next page" data-list-next />
    </div>
</nav>
