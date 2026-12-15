{{--
    F6b platform organization page (2026-12-10): one organization, its owners and its status, over
    GET platform/organizations/{id} (B11 P-056). Suspend / activate posts to the accepted endpoints;
    nothing is deleted. The organization is resolved on the server for the title only (the page shows
    what the API answers).
--}}
<x-layouts.platform :title="$organization->name">
    <x-slot:head>@vite(['resources/js/pages/platform.js', 'resources/js/pages/platform-billing.js'])</x-slot:head>

    <x-ui.breadcrumbs :items="['Organizations' => route('web.platform.organizations'), $organization->name => null]" />
    <x-ui.page-header :title="$organization->name" description="This organization's details, status and owners.">
        <x-slot:actions>
            <span class="ub-badge ub-badge--neutral" data-organization-status>–</span>
            <x-ui.button icon="ban" data-ub-open="organization-toggle" data-organization-toggle-open>Suspend</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-organization="{{ $organization->id }}">
        <x-ui.error-state title="The organization could not be loaded" text="Check the connection, then try again." data-org-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-org-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-detail" data-org-body aria-busy="true">
            <div class="ub-detail__main ub-stack">
                <x-ui.card title="Owners" description="The people who own this workspace and can reach its administration." :flush="true">
                    <x-ui.table caption="Owners of this organization" :caption-hidden="true" class="ub-table--dense" body="data-org-owners">
                        <x-slot:head>
                            <x-ui.th>Owner</x-ui.th>
                            <x-ui.th>Username</x-ui.th>
                            <x-ui.th>Status</x-ui.th>
                        </x-slot:head>
                        <tr><td colspan="3"><x-ui.skeleton :lines="2" label="Loading the owners" /></td></tr>
                    </x-ui.table>
                </x-ui.card>
                {{-- D-115 step C: this organization's invoices (GET platform/invoices?organization_id=). --}}
                <x-ui.card title="Invoices" :flush="true" data-org-invoices="{{ $organization->id }}">
                    <x-slot:actions><x-ui.button size="sm" icon="plus" data-ub-open="invoice-new" data-invoice-new data-organization-id="{{ $organization->id }}">New invoice</x-ui.button></x-slot:actions>
                    <x-ui.table caption="Invoices of this organization" :caption-hidden="true" class="ub-table--dense" body="data-org-invoices-body">
                        <x-slot:head><x-ui.th>Invoice</x-ui.th><x-ui.th>Due</x-ui.th><x-ui.th :numeric="true">Balance</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
                        <tr><td colspan="4"><x-ui.skeleton :lines="2" label="Loading invoices" /></td></tr>
                    </x-ui.table>
                    <p class="ub-muted ub-platform-note" data-org-invoices-summary></p>
                </x-ui.card>
            </div>
            <div class="ub-detail__side ub-stack">
                <x-ui.card title="Details">
                    <x-ui.key-value>
                        <dt>Short name</dt><dd class="ub-num" data-org="slug">–</dd>
                        <dt>Status</dt><dd><span class="ub-badge ub-badge--neutral" data-org="status">–</span></dd>
                        <dt>Created</dt><dd data-org="created">–</dd>
                        <dt>Active members</dt><dd class="ub-num" data-org="members">–</dd>
                    </x-ui.key-value>
                    <p class="ub-muted ub-dash__note">A suspended organization cannot sign in. Its records stay untouched.</p>
                </x-ui.card>
                {{-- D-108 step A: the subscription (B13, informational), over GET/PUT platform/organizations/{id}/subscription. --}}
                <x-ui.card title="Subscription" data-sub-card>
                    <x-slot:actions><x-ui.button size="sm" icon="pencil" data-ub-open="organization-subscription" data-sub-edit>Change</x-ui.button></x-slot:actions>
                    <p class="ub-muted" data-sub-none hidden>No plan is set for this organization yet.</p>
                    <x-ui.key-value data-sub-facts>
                        <dt>Plan</dt><dd data-sub="plan">–</dd>
                        <dt>Status</dt><dd><span class="ub-badge ub-badge--neutral" data-sub="status">–</span></dd>
                        <dt>Users</dt><dd class="ub-num" data-sub="users">–</dd>
                        <dt>Trial ends</dt><dd data-sub="trial">–</dd>
                        <dt>Paid until</dt><dd data-sub="period">–</dd>
                        <dt>Note</dt><dd data-sub="notes">–</dd>
                    </x-ui.key-value>
                    <p class="ub-muted ub-dash__note">The subscription status does not block access. Only Suspend stops an organization from signing in.</p>
                </x-ui.card>
            </div>
        </div>
    </div>

    <template id="organization-owner-row">
        <tr>
            <td class="ub-cell-main" data-field="name"></td>
            <td class="ub-muted" data-field="username"></td>
            <td data-slot="status"></td>
        </tr>
    </template>

    <x-ui.modal id="organization-toggle" title="Suspend organization" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/organizations/{{ $organization->id }}/suspend" data-ub-success="event" data-organization-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-organization-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" data-organization-toggle-submit>Suspend</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="organization-subscription" title="Change the subscription" size="sm">
        <form class="ub-stack" data-ub-api="PUT platform/organizations/{{ $organization->id }}/subscription" data-ub-success="event" data-sub-form novalidate>
            <x-ui.form-alert />
            <x-ui.select name="plan_id" id="sub-plan" label="Plan" placeholder="Choose a plan" :required="true" :options="[]" data-sub-plans />
            <x-ui.select name="status" id="sub-status" label="Status" :required="true" :options="['trial' => 'Trial', 'active' => 'Active', 'past_due' => 'Past due', 'cancelled' => 'Cancelled']" />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.input type="date" name="trial_ends_at" id="sub-trial" label="Trial ends" />
                <x-ui.input type="date" name="current_period_ends_at" id="sub-period" label="Paid until" />
            </div>
            <x-ui.textarea name="notes" id="sub-notes" label="Note" :rows="2" maxlength="255" hint="For example: paid by MoMo on 1 December, reference …" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Save subscription</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
    @include('platform.partials.invoice-new')
</x-layouts.platform>
