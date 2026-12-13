{{-- F6b platform sign-in: POST platform/auth/login on the separate `platform` guard (P-017). --}}
<x-layouts.auth title="Platform sign in">
    <div class="ub-auth__head">
        <h1>Platform sign in</h1>
        <p class="ub-muted">For Umucyo Bar platform administrators only.</p>
    </div>
    <form class="ub-stack" data-ub-api="POST platform/auth/login" data-ub-success="redirect"
        data-ub-redirect="{{ route('web.platform.organizations') }}" data-ub-guest novalidate>
        <x-ui.form-alert />
        <x-ui.input name="login" label="Username or e-mail" autocomplete="username" autocapitalize="none" spellcheck="false" :required="true" autofocus />
        <x-ui.password-input name="password" label="Password" :required="true" />
        <x-ui.button type="submit" variant="primary" size="lg" :block="true">Sign in</x-ui.button>
    </form>
    <p class="ub-muted">Organization members sign in on the workspace page, not here.</p>
</x-layouts.auth>
