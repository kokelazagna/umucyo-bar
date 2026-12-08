@props(['label'])
@php($id = 'nav-'.\Illuminate\Support\Str::slug($label))
<div {{ $attributes->class('ub-sidebar__group') }} role="group" aria-labelledby="{{ $id }}">
    <span class="ub-sidebar__group-label" id="{{ $id }}">{{ $label }}</span>
    <ul role="list">{{ $slot }}</ul>
</div>
