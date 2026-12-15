{{-- D-120: set up, or manage, the authenticator app and the backup codes (platform/me/authenticator*). --}}
@php($on = app(\App\Support\Auth\SecondFactor::class)->enabled($admin))
@php($left = $on ? app(\App\Support\Auth\SecondFactor::class)->backupCodesLeft($admin) : 0)
<x-ui.card title="Authenticator app" description="A 6-digit code from your phone, asked at sign-in and when you reset a forgotten password.">
    <div class="ub-stack ub-form-narrow" data-authenticator data-username="{{ $admin->username }}">
        @if ($on)
            <div class="ub-stack" data-authenticator-step="on">
                <h3 class="ub-card__title">Your account is protected <span class="ub-badge ub-badge--success">On</span></h3>
                <p>{{ $left }} of {{ \App\Support\Auth\SecondFactor::BACKUP_CODES }} backup codes left.</p>
                @if ($left <= 3)<x-ui.alert variant="warning" title="Few backup codes left">Create new ones, so a lost phone does not lock you out.</x-ui.alert>@endif
                <div class="ub-form-actions">
                    <x-ui.button icon="key-round" data-ub-open="authenticator-codes">New backup codes</x-ui.button>
                    <x-ui.button data-ub-open="authenticator-off">Turn off</x-ui.button>
                </div>
            </div>
        @else
            <div class="ub-stack" data-authenticator-step="start">
                <h3 class="ub-card__title">Not set up yet <span class="ub-badge ub-badge--warning">Off</span></h3>
                <p>Install an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator. Without it, you cannot reset a forgotten password yourself.</p>
                <form class="ub-stack" data-ub-api="POST platform/me/authenticator" data-ub-success="event" data-ub-reset novalidate>
                    <x-ui.form-alert />
                    <x-ui.password-input name="current_password" id="authenticator-password" label="Current password" :required="true" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Set up</x-ui.button></div>
                </form>
            </div>
            <div class="ub-stack" data-authenticator-step="scan" hidden>
                <h3 class="ub-card__title">Scan this code with the app</h3>
                <div class="ub-qr" data-authenticator-qr></div>
                <p>Cannot scan? Enter this key in the app: <strong class="ub-qr__key" data-authenticator-key></strong></p>
                <p><a class="ub-link" href="#" data-authenticator-link>Open in an app on this device</a></p>
                <form class="ub-stack" data-ub-api="POST platform/me/authenticator/confirm" data-ub-success="event" novalidate>
                    <x-ui.form-alert />
                    <x-ui.input name="code" id="authenticator-code" label="6-digit code" autocomplete="one-time-code" inputmode="numeric" maxlength="7" :required="true" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Turn on</x-ui.button></div>
                </form>
            </div>
        @endif
        <div class="ub-stack" data-authenticator-step="codes" hidden>
            <h3 class="ub-card__title">Save your backup codes</h3>
            <p>Each code works once, if you lose your phone. They are shown only now. Keep them somewhere safe, away from your password.</p>
            <ul class="ub-backup-codes" data-backup-codes></ul>
            <div class="ub-form-actions">
                <x-ui.button icon="download" data-codes-download>Download</x-ui.button>
                <x-ui.button icon="clipboard-list" data-codes-copy>Copy</x-ui.button>
            </div>
            <label class="ub-check"><input type="checkbox" data-codes-saved><span>I have saved these codes</span></label>
            <div class="ub-form-actions"><x-ui.button variant="primary" data-codes-done disabled>Done</x-ui.button></div>
        </div>
    </div>
</x-ui.card>

@if ($on)
    <x-ui.modal id="authenticator-codes" title="New backup codes" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/me/authenticator/backup-codes" data-ub-success="event" data-ub-reset data-new-codes-form novalidate>
            <x-ui.form-alert />
            <p>Your old backup codes stop working.</p>
            <x-ui.password-input name="current_password" id="codes-password" label="Current password" :required="true" />
            <x-ui.input name="code" id="codes-code" label="Authenticator or backup code" autocomplete="one-time-code" maxlength="20" :required="true" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Create new codes</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
    <x-ui.modal id="authenticator-off" title="Turn off the authenticator app" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/me/authenticator/disable" data-ub-success="reload" novalidate>
            <x-ui.form-alert />
            <p>Your password alone will open the console, and you will not be able to reset a forgotten password yourself.</p>
            <x-ui.password-input name="current_password" id="off-password" label="Current password" :required="true" />
            <x-ui.input name="code" id="off-code" label="Authenticator or backup code" autocomplete="one-time-code" maxlength="20" :required="true" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger">Turn off</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endif
