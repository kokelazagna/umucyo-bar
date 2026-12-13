{{--
    F6 users list (legacy users/index): the members of this organization with their role and status.
    Rows from GET users (all members, 100 a request), then search, role, status and paging run in the
    page (list helper, local mode) because the users API has no text search. Activate and deactivate
    go through POST users/{id}/toggle after a confirmation; records are never deleted (CLAUDE.md §9).
    You cannot change your own role or status, so your own row offers no toggle.
--}}
<x-layouts.app title="Users">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <x-ui.page-header title="Users" description="The people who can sign in to this organization, and what each of them may do.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" href="{{ route('web.admin.users.create') }}">New user</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-admin="users" data-current-user="{{ auth()->id() }}">
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter users">
            <div class="ub-field ub-filter-bar__search">
                <label for="users-q" class="ub-field__label">Search</label>
                <input type="search" id="users-q" name="q" class="ub-input" autocomplete="off" placeholder="Name, username, e-mail or phone" data-list-local>
            </div>
            <x-ui.select name="role" id="users-role" label="Role" :options="['' => 'All roles']" data-list-local data-users-roles />
            <x-ui.select name="status" id="users-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive']" data-list-local />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'users'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Users" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Member</x-ui.th>
                    <x-ui.th>Role</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Contact</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Last sign-in</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="6"><x-ui.skeleton :lines="4" label="Loading users" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No users found', 'No member matches these filters.'], 'error' => 'Users'])
            @include('partials.list-pager', ['label' => 'Users pages'])
        </x-ui.card>
    </div>

    <template id="user-row">
        <tr>
            <td class="ub-cell-main"><a class="ub-link" data-field="name"></a><span class="ub-muted ub-cell-sub" data-field="username"></span></td>
            <td data-field="role"></td>
            <td class="ub-hide-medium"><span data-field="email"></span><span class="ub-muted ub-cell-sub" data-field="phone"></span></td>
            <td class="ub-num ub-hide-medium" data-field="last"></td>
            <td data-slot="status"></td>
            {{-- The user page is both the view and the edit page, so the row offers Edit only. --}}
            @include('partials.row-actions', ['actions' => ['edit', 'toggle']])
        </tr>
    </template>

    <x-ui.modal id="user-toggle" title="Deactivate user" size="sm">
        <form class="ub-stack" data-ub-api="POST users/0/toggle" data-ub-success="event" data-user-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-user-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" data-user-toggle-submit>Deactivate</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
