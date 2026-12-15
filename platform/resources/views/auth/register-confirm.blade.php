{{-- D-130: the code sent to the new owner's e-mail. The bar is created when the code is right. --}}
<x-layouts.auth title="Confirm your e-mail">
    <div class="ub-auth__head">
        <h1>Check your e-mail</h1>
        <p class="ub-muted">We sent a 6-digit code to <strong>{{ $email }}</strong>. It works for {{ \App\Support\Landing\PendingSignUp::MINUTES }} minutes.</p>
    </div>
    <div class="ub-stack">
        @if (config('landing.legal_drafts') && config('mail.default') === 'log')
            <x-ui.alert variant="info" title="On this computer">No e-mail is sent. The code is at the end of the file storage/logs/laravel.log.</x-ui.alert>
        @endif
        <form class="ub-stack" data-ub-api="POST auth/register/confirm" data-ub-success="redirect" data-ub-redirect="{{ route('home') }}" data-ub-guest novalidate>
            <x-ui.form-alert />
            <x-ui.input name="code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" spellcheck="false" maxlength="9" :required="true" autofocus />
            <x-ui.button type="submit" variant="primary" size="lg" :block="true">Confirm and create my bar</x-ui.button>
        </form>
        <form class="ub-stack" data-ub-api="POST auth/register/resend" data-ub-guest novalidate>
            <x-ui.form-alert />
            <p class="ub-muted">No e-mail? Look in your spam folder first.</p>
            <x-ui.button type="submit" :block="true">Send a new code</x-ui.button>
        </form>
        <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('register') }}">Change my details</x-ui.link></div>
    </div>
</x-layouts.auth>
