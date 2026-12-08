{{-- Form-level message slot filled by api-form.js (non-field errors, e.g. wrong credentials, 429). --}}
<div {{ $attributes->class('ub-alert ub-alert--danger') }} role="alert" data-ub-form-error hidden>
    <x-ui.icon name="circle-alert" class="ub-alert__icon" />
    <div class="ub-alert__body"><p class="ub-alert__title" data-ub-form-error-text></p></div>
</div>
