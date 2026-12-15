{{-- D-120: new platform password from the e-mailed link plus a code. The API checks both. --}}
<x-layouts.auth title="Choose a new platform password">
    <div class="ub-auth__head">
        <h1>Choose a new password</h1>
        @if ($email !== '')<p class="ub-muted">For <strong>{{ $email }}</strong></p>@endif
    </div>
    @if ($token === '' || $email === '')
        <x-ui.error-state title="This link is not complete" text="Open the link from the e-mail again, or ask for a new one.">
            <x-slot:actions><x-ui.button variant="primary" href="{{ route('web.platform.password.request') }}">Ask for a new link</x-ui.button></x-slot:actions>
        </x-ui.error-state>
    @else
        <form class="ub-stack" data-ub-api="POST platform/auth/reset-password" data-ub-success="redirect" data-ub-redirect="{{ route('web.platform.login', ['reset' => 1]) }}" data-ub-guest novalidate>
            <x-ui.form-alert />
            <input type="hidden" name="email" value="{{ $email }}">
            <x-ui.input name="code" label="Authenticator or backup code" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="20" hint="The 6-digit code in your authenticator app, or a backup code." :required="true" autofocus />
            <x-ui.password-input name="password" label="New password" autocomplete="new-password" hint="At least 12 characters." :required="true" />
            <x-ui.password-input name="password_confirmation" label="Repeat the new password" autocomplete="new-password" :required="true" />
            <div class="ub-field"><input type="hidden" name="token" value="{{ $token }}"></div>
            <x-ui.button type="submit" variant="primary" size="lg" :block="true">Save new password</x-ui.button>
            <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('web.platform.password.request') }}">Ask for a new link</x-ui.link></div>
        </form>
    @endif
</x-layouts.auth>
