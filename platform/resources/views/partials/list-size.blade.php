{{--
    Rows per page of a list (resources/js/lib/list-page.js): only the number field, above the table in
    the filter toolbar (owner, 2026-12-08). The name stays for screen readers; it has no form name, so it
    is not sent as a filter. $id makes it unique on the page.
--}}
<select class="ub-select ub-select--sm" id="{{ $id }}-per-page" aria-label="Rows per page" title="Rows per page" data-list-per-page>
    @foreach ([10, 25, 50, 100] as $size)<option value="{{ $size }}" @selected($size === 25)>{{ $size }}</option>@endforeach
</select>
