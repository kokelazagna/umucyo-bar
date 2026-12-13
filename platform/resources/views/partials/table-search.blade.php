{{--
    Search of a small table inside a detail page (2026-12-10): filtered in the page by
    resources/js/lib/table-search.js (no request; these lists have no search parameter).
    $name makes the input id unique when a page has several of these tables; $label names the
    table for its accessible name; $placeholder is the hint.
--}}
<div class="ub-table-search" data-table-search role="search">
    <x-ui.search :name="$name" :label="'Search '.$label" :placeholder="$placeholder" />
</div>
