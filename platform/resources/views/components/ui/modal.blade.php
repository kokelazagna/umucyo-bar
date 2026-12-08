@props(['id', 'title', 'description' => null, 'size' => 'md'])
{{-- Native <dialog>: focus trap, Esc and inert background come from the browser. Open with data-ub-open="{id}". --}}
<dialog id="{{ $id }}" {{ $attributes->class(['ub-modal', 'ub-modal--'.$size => $size !== 'md']) }}
    aria-labelledby="{{ $id }}-title" @if ($description) aria-describedby="{{ $id }}-desc" @endif>
    <div class="ub-modal__header">
        <div>
            <h2 id="{{ $id }}-title" class="ub-card__title">{{ $title }}</h2>
            @if ($description)<p id="{{ $id }}-desc" class="ub-card__desc">{{ $description }}</p>@endif
        </div>
        <x-ui.button variant="tertiary" size="sm" icon="x" label="Close" data-ub-close />
    </div>
    <div class="ub-modal__body">{{ $slot }}</div>
    @isset($footer)<div class="ub-modal__footer">{{ $footer }}</div>@endisset
</dialog>
