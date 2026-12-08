@props(['caption', 'captionHidden' => false, 'id' => null])
{{-- Scrolls in its own focusable region (the only allowed horizontal scroll). Slots: head, default (tbody rows), foot. --}}
@php($id ??= 'tbl-'.\Illuminate\Support\Str::slug($caption))
<div class="ub-table-wrap" role="region" aria-labelledby="{{ $id }}-cap" tabindex="0">
    <table {{ $attributes->class('ub-table') }}>
        <caption id="{{ $id }}-cap" @class(['ub-visually-hidden' => $captionHidden])>{{ $caption }}</caption>
        @isset($head)<thead><tr>{{ $head }}</tr></thead>@endisset
        <tbody>{{ $slot }}</tbody>
        @isset($foot)<tfoot>{{ $foot }}</tfoot>@endisset
    </table>
</div>
