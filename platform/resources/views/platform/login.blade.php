{{--
    F6b platform sign-in: POST platform/auth/login on the separate `platform` guard (P-017). With an authenticator app
    (D-120) the API answers `second_factor` and the code form finishes the sign-in (platform/auth/challenge).
--}}
<x-layouts.auth title="Platform sign in">
    <x-slot:head>@vite('resources/js/pages/platform-account.js')</x-slot:head>
    <div data-platform-login data-next="{{ route('web.platform.overview') }}">
        <div class="ub-stack" data-login-password>
            <div class="ub-auth__head">
                <h1>Platform sign in</h1>
                <p class="ub-muted">For Umucyo Bar platform administrators only.</p>
            </div>
            @if (request()->boolean('reset'))
                <x-ui.alert variant="success" title="Password changed">Sign in with your new password.</x-ui.alert>
            @endif
            <form class="ub-stack" data-ub-api="POST platform/auth/login" data-ub-success="event" data-ub-guest novalidate>
                <x-ui.form-alert />
                <x-ui.input name="login" label="Username or e-mail" autocomplete="username" autocapitalize="none" spellcheck="false" :required="true" autofocus />
                <x-ui.password-input name="password" label="Password" :required="true" />
                <div class="ub-auth__row"><x-ui.link href="{{ route('web.platform.password.request') }}">Forgot your password?</x-ui.link></div>
                <x-ui.button type="submit" variant="primary" size="lg" :block="true">Sign in</x-ui.button>
            </form>
            <p class="ub-muted">Organization members sign in on the workspace page, not here.</p>
        </div>
        <div class="ub-stack" data-login-code hidden>
            <div class="ub-auth__head">
                <h1>Enter your code</h1>
                <p class="ub-muted">Open your authenticator app and enter the 6-digit code for Umucyo Bar. No phone? Use one of your backup codes.</p>
            </div>
            <form class="ub-stack" data-ub-api="POST platform/auth/challenge" data-ub-success="event" data-ub-guest novalidate>
                <x-ui.form-alert />
                <x-ui.input name="code" label="Code" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="20" :required="true" />
                <x-ui.button type="submit" variant="primary" size="lg" :block="true">Continue</x-ui.button>
                <x-ui.button variant="tertiary" :block="true" data-login-back>Back to the password</x-ui.button>
            </form>
        </div>
    </div>
</x-layouts.auth>
