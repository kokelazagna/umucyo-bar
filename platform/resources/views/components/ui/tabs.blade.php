@props(['id', 'tabs' => [], 'active' => null, 'label' => null])
{{-- WAI-ARIA tabs with arrow-key navigation (tabs.js). Panels: <x-ui.tab-panel :tabs="$id" name="…"> in the slot. --}}
@php($active ??= array_key_first($tabs))
<div {{ $attributes->class('ub-tabs') }} data-ub-tabs>
    <div class="ub-tabs__list" role="tablist" @if ($label) aria-label="{{ $label }}" @endif>
        @foreach ($tabs as $name => $text)
            <button type="button" role="tab" class="ub-tabs__tab" id="{{ $id }}-{{ $name }}-tab" aria-controls="{{ $id }}-{{ $name }}-panel"
                aria-selected="{{ $name === $active ? 'true' : 'false' }}" tabindex="{{ $name === $active ? '0' : '-1' }}">{{ $text }}</button>
        @endforeach
    </div>
    {{ $slot }}
</div>
