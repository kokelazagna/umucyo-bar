{{--
    F6 new user and user page (legacy users/form). The member is read with GET users/{id} and saved
    with POST users or PUT users/{id}; the roles of the organization come from GET roles.
    The owner cannot change their own role or status (the server enforces it too). Account fields
    (name, username, e-mail, phone, password) belong to the user's home organization: for a member
    of another organization they are shown read only and only role and status are saved here.
--}}
@php
    $self = $member !== null && (int) $member->user_id === (int) auth()->id();
    $home = $member === null || \App\Support\Admin\Members::isHome($member);
    $status = $member ? \App\Support\Admin\Members::status($member) : 'active';
    $title = $member ? $member->user->full_name : 'New user';
@endphp
<x-layouts.app :title="$title">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <div class="ub-stack" data-ub-admin="user" data-user-id="{{ $member?->user_id ?? '' }}"
        data-self="{{ $self ? '1' : '0' }}" data-home="{{ $home ? '1' : '0' }}"
        data-user-name="{{ $member?->user->full_name }}">
        <x-ui.breadcrumbs :items="['Users' => route('web.admin.users.index'), $title => null]" />
        <x-ui.page-header :title="$title" :description="$member ? 'Contact details, role and password. What a role may do is checked on the server for every action.' : 'Add a member to this organization. They sign in with the username and password you set here.'">
            @if ($member)
                <x-slot:actions><span class="ub-badge ub-badge--neutral" data-user-status></span></x-slot:actions>
            @endif
        </x-ui.page-header>

        @if ($member)
            <x-ui.error-state title="The user could not be loaded" text="Check the connection, then try again." data-user-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-user-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        @endif

        @if ($self)
            <x-ui.alert variant="info" title="This is your own account">You cannot change your own role or status, so you can never lock yourself out.</x-ui.alert>
        @elseif (! $home)
            <x-ui.alert variant="info" title="This account is managed by its own organization">Its name, username, e-mail and password are changed there. Here you can change the role and status in this organization.</x-ui.alert>
        @endif

        <form class="ub-stack" data-user-form novalidate
            data-ub-api="{{ $member ? 'PUT users/'.$member->user_id : 'POST users' }}"
            data-ub-success="{{ $member ? 'toast' : 'event' }}"
            @if ($member) data-ub-message="Changes saved." @endif
            aria-busy="{{ $member ? 'true' : 'false' }}">
            <x-ui.form-alert />

            <x-ui.card title="Details">
                <div class="ub-form-grid ub-form-grid--2">
                    <x-ui.input name="full_name" id="user-full-name" label="Full name" :required="true" maxlength="120" autocomplete="name" />
                    <x-ui.input name="username" id="user-username" label="Username" :required="true" maxlength="50" autocomplete="off"
                        hint="3 to 50 characters: letters, digits, dot, dash or underscore." />
                    <x-ui.input type="email" name="email" id="user-email" label="E-mail" maxlength="120" autocomplete="off" hint="Used for password recovery." />
                    <x-ui.input type="tel" name="phone" id="user-phone" label="Phone" maxlength="20" autocomplete="off" />
                    <x-ui.select name="role_id" id="user-role" label="Role" placeholder="Choose a role" :required="true" data-user-roles />
                    <x-ui.select name="status" id="user-status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$status" />
                </div>
            </x-ui.card>

            <x-ui.card title="Password" description="{{ $member ? 'Leave both fields empty to keep the current password.' : 'At least 8 characters, with a letter and a number.' }}">
                <div class="ub-form-grid ub-form-grid--2" data-user-password>
                    <x-ui.password-input name="password" label="Password" autocomplete="new-password" :required="$member === null" />
                    <x-ui.password-input name="password_confirmation" label="Repeat the password" autocomplete="new-password" :required="$member === null" />
                </div>
                <p class="ub-muted ub-dash__note">Passwords are stored as secure bcrypt hashes and can never be read back. A password change signs the member out on their other devices.</p>
            </x-ui.card>

            <div class="ub-form-actions ub-form-actions--page">
                <x-ui.button href="{{ route('web.admin.users.index') }}">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check" data-user-save>{{ $member ? 'Save changes' : 'Create user' }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.app>
