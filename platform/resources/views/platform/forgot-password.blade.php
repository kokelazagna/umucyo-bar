{{-- D-120: the same neutral answer whether or not the address exists. The reset also needs an authenticator or backup code. --}}
<x-layouts.auth title="Forgot platform password">
    <div data-ub-swap>
        <div class="ub-auth__head">
            <h1>Forgot your password?</h1>
            <p class="ub-muted">Enter the e-mail address of your platform account. You will need two things: the link we send you, and a code from your authenticator app or a backup code.</p>
        </div>
        <form class="ub-stack" data-ub-api="POST platform/auth/forgot-password" data-ub-success="swap" data-ub-guest novalidate>
            <x-ui.form-alert />
            <x-ui.input type="email" name="email" label="E-mail" autocomplete="email" :required="true" autofocus />
            <x-ui.button type="submit" variant="primary" size="lg" :block="true">Send reset link</x-ui.button>
            <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('web.platform.login') }}">Back to sign in</x-ui.link></div>
        </form>
    </div>
    <div data-ub-swap-target hidden>
        <x-ui.success-state title="Check your e-mail" text="If a platform account uses this address, instructions are on their way. A reset link works for {{ \App\Http\Controllers\Platform\PlatformPasswordResetController::MINUTES }} minutes.">
            <x-slot:actions><x-ui.button href="{{ route('web.platform.login') }}">Back to sign in</x-ui.button></x-slot:actions>
        </x-ui.success-state>
    </div>
</x-layouts.auth>
