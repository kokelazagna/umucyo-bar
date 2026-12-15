{{--
    D-108 step A: plans (B13 G6, GET/POST/PUT platform/plans). A plan is a name, its limits and (D-115) its
    prices in RWF, VAT not applicable; a retired plan cannot be given to an organization and is never deleted.
    Billing uses the prices when an invoice is issued; changing a price never changes an issued invoice.
--}}
<x-layouts.platform title="Plans">
    <x-slot:head>@vite('resources/js/pages/platform-console.js')</x-slot:head>

    <x-ui.page-header title="Plans" description="The plans an organization can be on, with their limits and prices.">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-ub-open="plan-dialog" data-plan-new>New plan</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-platform-plans>
        <x-ui.alert variant="info" title="Prices are in RWF, VAT not applicable">
            <p>New invoices use these prices. Changing a price never changes an invoice already issued.</p>
        </x-ui.alert>
        <x-ui.card :flush="true">
            <x-ui.table caption="Plans" :caption-hidden="true" class="ub-table--dense" body="data-plans-body">
                <x-slot:head>
                    <x-ui.th>Plan</x-ui.th>
                    <x-ui.th :numeric="true">Per month</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Per year</x-ui.th>
                    <x-ui.th :numeric="true">Users</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Outlets</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th :numeric="true" class="ub-hide-narrow">Organizations</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="8"><x-ui.skeleton :lines="3" label="Loading plans" /></td></tr>
            </x-ui.table>
            <x-ui.empty-state title="No plans yet" text="Add the plans you sell, for example Bar and Bar & Restaurant." data-plans-empty hidden />
            <x-ui.error-state title="Plans could not be loaded" text="Check the connection, then try again." data-plans-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-plans-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        </x-ui.card>
    </div>

    <template id="plan-row">
        <tr>
            <td class="ub-cell-main"><span data-field="name"></span><span class="ub-muted ub-cell-sub" data-field="code"></span></td>
            <td class="ub-num ub-nowrap" data-field="monthly"></td>
            <td class="ub-num ub-nowrap ub-hide-narrow" data-field="yearly"></td>
            <td class="ub-num" data-field="users"></td>
            <td class="ub-num ub-hide-narrow" data-field="outlets"></td>
            <td data-slot="status"></td>
            <td class="ub-num ub-hide-narrow" data-field="organizations"></td>
            <td class="ub-table__actions"><x-ui.button size="sm" variant="tertiary" icon="pencil" label="Edit" class="ub-row-action" data-ub-open="plan-dialog" data-plan-edit /></td>
        </tr>
    </template>

    <x-ui.modal id="plan-dialog" title="Plan" size="sm">
        <form class="ub-stack" data-ub-api="POST platform/plans" data-ub-success="event" data-plan-form novalidate>
            <x-ui.form-alert />
            <x-ui.input name="code" id="plan-code" label="Code" :required="true" maxlength="40" hint="2 to 40 lowercase letters, digits, dash or underscore, for example bar_restaurant. It cannot be changed later." data-plan-code />
            <x-ui.input name="name" id="plan-name" label="Name" :required="true" maxlength="80" hint="Shown to you and on the organization's page, for example Bar & Restaurant." />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.input type="number" name="max_users" id="plan-users" label="Users" min="1" max="100000" hint="Empty: no limit." />
                <x-ui.input type="number" name="max_locations" id="plan-outlets" label="Outlets" min="1" max="100000" hint="Empty: no limit. Not enforced yet." />
            </div>
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.input type="number" name="price_monthly" id="plan-monthly" label="Price per month (RWF)" min="0" max="100000000" step="1" hint="Empty: not sold monthly. 0: free." />
                <x-ui.input type="number" name="price_yearly" id="plan-yearly" label="Price per year (RWF)" min="0" max="100000000" step="1" hint="Empty: not sold yearly." />
            </div>
            <div data-plan-status-field hidden>
                <x-ui.select name="status" id="plan-status" label="Status" :options="['active' => 'Active (can be given)', 'retired' => 'Retired (kept for its organizations)']" />
            </div>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Save plan</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.platform>
