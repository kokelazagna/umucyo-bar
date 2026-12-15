{{-- F1 sign-in. Posts to /api/v1/auth/login through api-form.js; the session cookie is set by the API. --}}
<x-layouts.auth title="Sign in">
    <div class="ub-auth__head">
        <h1>Sign in</h1>
        <p class="ub-muted">Welcome back. Sign in to your workspace.</p>
    </div>
    @if ($reset)
        <x-ui.alert variant="success" title="Password changed">Sign in with your new password.</x-ui.alert>
    @endif
    <form class="ub-stack" data-ub-api="POST auth/login" data-ub-success="redirect" data-ub-redirect="{{ $return ?? route('home') }}" data-ub-guest novalidate>
        <x-ui.form-alert />
        <x-ui.input name="login" label="Username or e-mail" autocomplete="username" autocapitalize="none" spellcheck="false" :required="true" autofocus />
        <x-ui.password-input name="password" label="Password" :required="true" />
        <div class="ub-auth__row"><x-ui.link href="{{ route('password.request') }}">Forgot password?</x-ui.link></div>
        <x-ui.button type="submit" variant="primary" size="lg" :block="true">Sign in</x-ui.button>
        @if (\App\Http\Controllers\Auth\RegistrationController::open())
            <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('register') }}">New here? Start a free trial</x-ui.link></div>
        @endif
    </form>
</x-layouts.auth>
