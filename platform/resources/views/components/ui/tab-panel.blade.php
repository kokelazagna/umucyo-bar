@props(['tabs', 'name', 'active' => false])
<div {{ $attributes->class('ub-tabs__panel') }} role="tabpanel" id="{{ $tabs }}-{{ $name }}-panel" aria-labelledby="{{ $tabs }}-{{ $name }}-tab" tabindex="0" @unless ($active) hidden @endunless>{{ $slot }}</div>
