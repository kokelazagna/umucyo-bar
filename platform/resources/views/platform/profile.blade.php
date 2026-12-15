{{--
    D-119: the platform administrator's own name, e-mail, password and theme, over PUT platform/me and platform/me/password.
    D-120: the authenticator app (Security tab).
--}}
@php($admin = auth('platform')->user())
<x-layouts.platform title="Profile">
    <x-slot:head>@vite('resources/js/pages/platform-account.js')</x-slot:head>
    <x-ui.page-header title="Profile" description="Your own platform administrator account." />

    <x-ui.tabs id="account" label="Account sections" :tabs="['profile' => 'Profile', 'password' => 'Password', 'security' => 'Security', 'appearance' => 'Appearance']" data-ub-tabs-hash>
        <x-ui.tab-panel tabs="account" name="profile" :active="true">
            <x-ui.card title="Profile" description="Your name appears on the invoices you issue and in the audit log.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT platform/me" data-ub-success="reload" novalidate>
                    <x-ui.form-alert />
                    <x-ui.input name="full_name" label="Full name" :value="$admin->full_name" autocomplete="name" :required="true" />
                    <x-ui.input name="username" label="Username" :value="$admin->username" readonly hint="Usernames cannot be changed." />
                    <x-ui.input type="email" name="email" label="E-mail" :value="$admin->email" autocomplete="email" :required="true" hint="You can also sign in with it." />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Save profile</x-ui.button></div>
                </form>
            </x-ui.card>
        </x-ui.tab-panel>
        <x-ui.tab-panel tabs="account" name="password">
            <x-ui.card title="Password" description="Changing it signs you out on your other devices.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT platform/me/password" data-ub-success="toast" data-ub-reset novalidate>
                    <x-ui.form-alert />
                    <x-ui.password-input name="current_password" label="Current password" :required="true" />
                    <x-ui.password-input name="password" label="New password" autocomplete="new-password" hint="At least 12 characters." :required="true" />
                    <x-ui.password-input name="password_confirmation" label="Repeat the new password" autocomplete="new-password" :required="true" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Change password</x-ui.button></div>
                </form>
            </x-ui.card>
        </x-ui.tab-panel>
        <x-ui.tab-panel tabs="account" name="security">
            @include('platform.partials.authenticator', ['admin' => $admin])
        </x-ui.tab-panel>
        <x-ui.tab-panel tabs="account" name="appearance">
            <x-ui.card title="Appearance" description="Saved on this device.">
                <div class="ub-form-narrow">
                    <x-ui.radio-group name="theme" legend="Theme" variant="segmented" value="system" data-ub-theme-radio
                        :options="['light' => ['Light', 'Bright surfaces'], 'dark' => ['Dark', 'Easier at night'], 'system' => ['System', 'Follow this device']]" />
                </div>
            </x-ui.card>
        </x-ui.tab-panel>
    </x-ui.tabs>
</x-layouts.platform>
