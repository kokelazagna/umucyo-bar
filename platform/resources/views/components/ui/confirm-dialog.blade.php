@props([
    'id',
    'title',
    'message',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    'variant' => 'danger',   // danger or primary
    'action' => null,        // POST target; without it the dialog only returns "confirm" (form method="dialog")
    'method' => 'POST',
])
{{-- Names the object and the consequence. Cancel takes the initial focus for destructive actions. --}}
<dialog id="{{ $id }}" {{ $attributes->class(['ub-modal', 'ub-modal--sm']) }} role="alertdialog" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-desc">
    <form @if ($action) method="post" action="{{ $action }}" @else method="dialog" @endif data-ub-once>
        @if ($action)
            @csrf
            @unless (strtoupper($method) === 'POST') @method($method) @endunless
        @endif
        <div class="ub-modal__header"><h2 id="{{ $id }}-title" class="ub-card__title">{{ $title }}</h2></div>
        <div class="ub-modal__body"><p id="{{ $id }}-desc">{{ $message }}</p>{{ $slot }}</div>
        <div class="ub-modal__footer">
            <x-ui.button data-ub-close :autofocus="$variant === 'danger'">{{ $cancelLabel }}</x-ui.button>
            <x-ui.button type="submit" :variant="$variant" value="confirm">{{ $confirmLabel }}</x-ui.button>
        </div>
    </form>
</dialog>
