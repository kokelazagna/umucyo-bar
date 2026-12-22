{{-- D-123 self sign-up: POST auth/register sends a code to the e-mail address (D-130); the next page creates the bar. --}}
<x-layouts.auth title="Start your free trial" :wide="true">
    <div class="ub-auth__head">
        <h1>Start your free trial</h1>
        <p class="ub-muted">{{ config('landing.trial_days') }} days free, for up to 5 people. No payment details needed.</p>
    </div>
    <form class="ub-stack" data-ub-api="POST auth/register" data-ub-success="redirect" data-ub-redirect="{{ route('register.confirm') }}" data-ub-guest novalidate>
        <x-ui.form-alert />
        {{-- Two fields per row from 768 px (owner, 2026-12-22); one per row on a phone. --}}
        <div class="ub-form-grid ub-form-grid--2">
        <x-ui.input name="bar_name" :value="$typed['bar_name'] ?? null" label="Name of your bar" autocomplete="organization" maxlength="150" :required="true" autofocus />
        <x-ui.input name="full_name" :value="$typed['full_name'] ?? null" label="Your name" autocomplete="name" maxlength="120" :required="true" />
        <x-ui.input type="tel" name="phone" :value="$typed['phone'] ?? null" label="Phone" autocomplete="tel" maxlength="20" :required="true" />
        <x-ui.input type="email" name="email" :value="$typed['email'] ?? null" label="E-mail" autocomplete="email" maxlength="120" hint="We send a code to this address. You also sign in with it." :required="true" />
        <x-ui.password-input name="password" label="Password" autocomplete="new-password" hint="At least 8 characters, with a letter and a digit." :required="true" />
        </div>
        {{-- D-129: the links open in a new tab, so nothing typed here is lost. --}}
        <div class="ub-field">
            <label class="ub-check" for="accept-terms">
                <input type="checkbox" id="accept-terms" name="accept_terms" value="1" required aria-required="true">
                <span>I accept the <a href="{{ route('legal', 'terms') }}" target="_blank" rel="noopener">terms of service<span class="ub-visually-hidden"> (opens in a new tab)</span></a> for my bar, and I have read the <a href="{{ route('legal', 'privacy') }}" target="_blank" rel="noopener">privacy notice<span class="ub-visually-hidden"> (opens in a new tab)</span></a>.</span>
            </label>
        </div>
        {{-- Honeypot: people never see it, form robots fill it in. --}}
        <div class="ub-visually-hidden" aria-hidden="true">
            <label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>
        <x-ui.button type="submit" variant="primary" size="lg" :block="true">Continue</x-ui.button>
        <div class="ub-auth__row ub-auth__row--center"><x-ui.link href="{{ route('login') }}">I already have an account</x-ui.link></div>
    </form>
</x-layouts.auth>
