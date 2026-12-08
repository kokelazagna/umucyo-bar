@props(['id', 'title', 'description' => null])
{{-- Side panel (bottom sheet below 768 px) for details and secondary forms. Native <dialog>, opened with data-ub-open. --}}
<dialog id="{{ $id }}" {{ $attributes->class('ub-drawer') }} aria-labelledby="{{ $id }}-title" @if ($description) aria-describedby="{{ $id }}-desc" @endif>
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
