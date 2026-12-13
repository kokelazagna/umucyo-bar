{{--
    F6 organization (legacy has no screen; B11 P-052/P-057): the session organization's details.
    GET organization shows it and PUT organization renames it (the change is audited). The plan and
    usage come read only from GET organization/subscription and are set by the platform administrator.
--}}
<x-layouts.app title="Organization">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <x-ui.page-header title="Organization" description="This organization's name and details. Every page, report, export and audit entry is scoped to it." />

    <div class="ub-stack" data-ub-admin="organization">
        <x-ui.error-state title="The organization could not be loaded" text="Check the connection, then try again." data-org-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-org-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-stack" data-org-body aria-busy="true">
            <x-ui.card title="Name" description="Shown in the shell, on printed receipts and in exports.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT organization" data-ub-success="toast" data-ub-message="Organization name saved." data-org-form novalidate>
                    <x-ui.form-alert />
                    <x-ui.input name="name" id="org-name" label="Organization name" :required="true" minlength="2" maxlength="150" hint="2 to 150 characters." />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary" icon="check">Save name</x-ui.button></div>
                </form>
            </x-ui.card>

            <x-ui.card title="Details">
                <x-ui.key-value>
                    <dt>Slug</dt><dd class="ub-num" data-org="slug">–</dd>
                    <dt>Status</dt><dd><span class="ub-badge ub-badge--neutral" data-org="status">–</span></dd>
                    <dt>Created</dt><dd data-org="created">–</dd>
                    <dt>Members</dt><dd class="ub-num" data-org="members">–</dd>
                </x-ui.key-value>
                <p class="ub-muted ub-dash__note">A suspended organization cannot sign in. Only the platform administrator can suspend or restore it.</p>
            </x-ui.card>

            <x-ui.card title="Plan and usage" description="Read only: the platform administrator sets the plan.">
                <div class="ub-stack ub-stack--sm" data-org-plan>
                    <x-ui.skeleton :lines="3" label="Loading the plan" />
                </div>
                <p class="ub-muted" data-org-plan-empty hidden>No plan is assigned to this organization yet.</p>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
