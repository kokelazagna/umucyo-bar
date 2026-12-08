{{-- F1 (B13 G1): the same neutral answer whether or not the address exists (no account enumeration). --}}
<x-layouts.auth title="Forgot password">
    <div data-ub-swap>
        <div class="ub-auth__head">
            <h1>Forgot your password?</h1>
            <p class="ub-muted">Enter the e-mail address of your account and we will send you a link to choose a new password.</p>
        </div>
        <form class="ub-stack" data-ub-api="POST auth/forgot-password" data-ub-success="swap" data-ub-guest novalidate>
            <x-ui.form-alert />
            <x-ui.input type="email" name="email" label="E-mail" autocomplete="email" :required="true" autofocus />
            <x-ui.button type="submit" variant="primary" size="lg" :block="true">Send reset link</x-ui.button>
            <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('login') }}">Back to sign in</x-ui.link></div>
        </form>
    </div>
    <div data-ub-swap-target hidden>
        <x-ui.success-state title="Check your e-mail" text="If an account uses this address, a reset link is on its way. The link works for 60 minutes.">
            <x-slot:actions><x-ui.button href="{{ route('login') }}">Back to sign in</x-ui.button></x-slot:actions>
        </x-ui.success-state>
    </div>
</x-layouts.auth>
