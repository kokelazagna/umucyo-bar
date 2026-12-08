@props(['caption', 'captionHidden' => false, 'id' => null, 'listBody' => false, 'body' => null])
{{-- Scrolls in its own focusable region (the only allowed horizontal scroll). Slots: head, default (tbody rows), foot.
     list-body marks the tbody that resources/js/lib/list-page.js fills (data-list-body); body names another
     data attribute for a tbody filled by a page script (e.g. body="data-dash-recent"). --}}
@php($id ??= 'tbl-'.\Illuminate\Support\Str::slug($caption))
<div class="ub-table-wrap" role="region" aria-labelledby="{{ $id }}-cap" tabindex="0">
    <table {{ $attributes->class('ub-table') }}>
        <caption id="{{ $id }}-cap" @class(['ub-visually-hidden' => $captionHidden])>{{ $caption }}</caption>
        @isset($head)<thead><tr>{{ $head }}</tr></thead>@endisset
        <tbody @if ($listBody) data-list-body @endif @if ($body) {{ $body }} @endif>{{ $slot }}</tbody>
        @isset($foot)<tfoot>{{ $foot }}</tfoot>@endisset
    </table>
</div>
