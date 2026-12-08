{{-- F1 (B13 G1): new password from the e-mailed link. The token is checked by the API. --}}
<x-layouts.auth title="Choose a new password">
    <div class="ub-auth__head">
        <h1>Choose a new password</h1>
        @if ($email !== '')<p class="ub-muted">For <strong>{{ $email }}</strong></p>@endif
    </div>
    @if ($token === '' || $email === '')
        <x-ui.error-state title="This link is not complete" text="Open the link from the e-mail again, or ask for a new one.">
            <x-slot:actions><x-ui.button variant="primary" href="{{ route('password.request') }}">Ask for a new link</x-ui.button></x-slot:actions>
        </x-ui.error-state>
    @else
        <form class="ub-stack" data-ub-api="POST auth/reset-password" data-ub-success="redirect" data-ub-redirect="{{ route('login', ['reset' => 1]) }}" data-ub-guest novalidate>
            <x-ui.form-alert />
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <x-ui.password-input name="password" label="New password" autocomplete="new-password" hint="At least 8 characters, with a letter and a number." :required="true" autofocus />
            <x-ui.password-input name="password_confirmation" label="Repeat the new password" autocomplete="new-password" :required="true" />
            <x-ui.button type="submit" variant="primary" size="lg" :block="true">Save new password</x-ui.button>
            <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('password.request') }}">Ask for a new link</x-ui.link></div>
        </form>
    @endif
</x-layouts.auth>
