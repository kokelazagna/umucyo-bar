{{-- F1 (B13 G2): own profile, password and theme, through /api/v1/auth/profile, /password and /preferences. --}}
@php($u = \Illuminate\Support\Facades\Auth::user())
<x-layouts.app title="Profile and settings">
    <x-ui.page-header title="Profile and settings" description="Your own account. Your role and organization are managed by the owner." />

    <x-ui.tabs id="account" label="Account sections" :tabs="['profile' => 'Profile', 'password' => 'Password', 'appearance' => 'Appearance']" data-ub-tabs-hash>
        <x-ui.tab-panel tabs="account" name="profile" :active="true">
            <x-ui.card title="Profile" description="Your name appears on receipts and in the audit log.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT auth/profile" data-ub-success="toast" data-ub-message="Profile saved." novalidate>
                    <x-ui.form-alert />
                    <x-ui.input name="full_name" label="Full name" :value="$u->full_name" autocomplete="name" :required="true" />
                    <x-ui.input name="username" label="Username" :value="$u->username" readonly hint="Only the owner can change usernames." />
                    <x-ui.input type="email" name="email" label="E-mail" :value="$u->email" autocomplete="email" hint="Used for password recovery." />
                    <x-ui.input type="tel" name="phone" label="Phone" :value="$u->phone" autocomplete="tel" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Save profile</x-ui.button></div>
                </form>
            </x-ui.card>
        </x-ui.tab-panel>
        <x-ui.tab-panel tabs="account" name="password">
            <x-ui.card title="Password" description="Changing it signs you out on your other devices.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT auth/password" data-ub-success="toast" data-ub-reset novalidate>
                    <x-ui.form-alert />
                    <x-ui.password-input name="current_password" label="Current password" :required="true" />
                    <x-ui.password-input name="password" label="New password" autocomplete="new-password" hint="At least 8 characters, with a letter and a number." :required="true" />
                    <x-ui.password-input name="password_confirmation" label="Repeat the new password" autocomplete="new-password" :required="true" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Change password</x-ui.button></div>
                </form>
            </x-ui.card>
        </x-ui.tab-panel>
        <x-ui.tab-panel tabs="account" name="appearance">
            <x-ui.card title="Appearance" description="Saved to your account, so every device you sign in on uses it.">
                <div class="ub-form-narrow">
                    <x-ui.radio-group name="theme" legend="Theme" variant="segmented" :value="$shell['theme']" data-ub-theme-radio
                        :options="['light' => ['Light', 'Bright surfaces'], 'dark' => ['Dark', 'Easier at night'], 'system' => ['System', 'Follow this device']]" />
                </div>
            </x-ui.card>
        </x-ui.tab-panel>
    </x-ui.tabs>
</x-layouts.app>
