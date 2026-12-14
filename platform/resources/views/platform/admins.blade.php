{{--
    D-108 step A: platform administrators (B13 G3, GET/POST platform/admins, POST …/disable|enable).
    Disabled, never deleted. The API refuses disabling yourself and the last active administrator.
--}}
<x-layouts.platform title="Platform admins">
    <x-slot:head>@vite('resources/js/pages/platform-console.js')</x-slot:head>

    <x-ui.page-header title="Platform admins" description="The people who run Umucyo Bar itself. They never see inside an organization's sales, stock or cash.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="user-plus" data-ub-open="admin-dialog">New admin</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-admins data-me="{{ auth('platform')->id() }}">
        <x-ui.card :flush="true">
            <x-ui.table caption="Platform admins" :caption-hidden="true" class="ub-table--dense" body="data-admins-body">
                <x-slot:head>
                    <x-ui.th>Admin</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">E-mail</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Last sign-in</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="5"><x-ui.skeleton :lines="2" label="Loading admins" /></td></tr>
            </x-ui.table>
            <x-ui.error-state title="Admins could not be loaded" text="Check the connection, then try again." data-admins-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-admins-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        </x-ui.card>
    </div>

    <template id="admin-row">
        <tr>
            <td class="ub-cell-main"><span data-field="name"></span><span class="ub-muted ub-cell-sub" data-field="username"></span></td>
            <td class="ub-hide-narrow" data-field="email"></td>
            <td data-slot="status"></td>
            <td class="ub-hide-medium" data-field="last"></td>
            <td class="ub-table__actions"><x-ui.button size="sm" variant="tertiary" icon="ban" label="Disable" class="ub-row-action" data-admin-toggle /></td>
        </tr>
    </template>

    <x-ui.modal id="admin-dialog" title="New platform admin" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/admins" data-ub-success="event" data-ub-reset data-admin-form novalidate>
            <x-ui.form-alert />
            <x-ui.input name="full_name" id="admin-name" label="Full name" :required="true" maxlength="120" autocomplete="off" />
            <x-ui.input name="username" id="admin-username" label="Username" :required="true" maxlength="50" autocomplete="off" hint="Letters, digits, dot, dash or underscore." />
            <x-ui.input type="email" name="email" id="admin-email" label="E-mail" :required="true" maxlength="120" autocomplete="off" />
            <x-ui.password-input name="password" id="admin-password" label="Password" autocomplete="new-password" :required="true" hint="At least 12 characters." />
            <x-ui.password-input name="password_confirmation" id="admin-password2" label="Repeat the password" autocomplete="new-password" :required="true" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Add admin</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="admin-toggle" title="Disable admin" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/admins/0/disable" data-ub-success="event" data-admin-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-admin-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" data-admin-toggle-submit>Disable</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.platform>
