@props(['name' => 'q', 'label' => 'Search', 'value' => null, 'placeholder' => 'Search…', 'action' => null])
{{-- role="search" form; the clear button appears when there is text (search.js). --}}
@php($id = 'f-search-'.$name)
<form role="search" method="get" @if ($action) action="{{ $action }}" @endif {{ $attributes->class('ub-search') }} data-ub-search>
    <label for="{{ $id }}" class="ub-visually-hidden">{{ $label }}</label>
    <x-ui.icon name="search" size="sm" class="ub-search__icon" />
    <input type="search" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}" class="ub-input" autocomplete="off">
    <x-ui.button variant="tertiary" size="sm" icon="x" label="Clear search" class="ub-search__clear" data-ub-search-clear :hidden="blank($value)" />
</form>
