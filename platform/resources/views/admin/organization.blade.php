{{--
    F6 organization (legacy has no screen; B11 P-052/P-057): the session organization's details.
    GET organization shows it and PUT organization saves its name and business details (audited).
    The logo has its own PUT and DELETE organization/logo (D-143). The plan and
    usage come read only from GET organization/subscription and are set by the platform administrator.
--}}
<x-layouts.app title="Organization">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <x-ui.page-header title="Organization" description="Your business as your customers see it: its name, contacts and logo on receipts and documents." />

    <div class="ub-stack" data-ub-admin="organization">
        <x-ui.error-state title="The organization could not be loaded" text="Check the connection, then try again." data-org-error hidden>
            <x-slot:actions><x-ui.button icon="refresh-cw" data-org-retry>Try again</x-ui.button></x-slot:actions>
        </x-ui.error-state>

        <div class="ub-stack" data-org-body aria-busy="true">
            <x-ui.card title="Business details" description="Printed on receipts, statements, purchase invoices and reports. Leave a field empty to leave it out.">
                <form class="ub-stack ub-form-narrow" data-ub-api="PUT organization" data-ub-success="toast" data-ub-message="Business details saved." data-org-form novalidate>
                    <x-ui.form-alert />
                    <x-ui.input name="name" id="org-name" label="Business name" :required="true" minlength="2" maxlength="150" hint="2 to 150 characters. Shown at the top of every page and document." />
                    <x-ui.input name="legal_name" id="org-legal-name" label="Registered name" maxlength="150" hint="Only if it differs from the business name." />
                    <x-ui.input name="tin" id="org-tin" label="TIN" inputmode="numeric" maxlength="9" hint="9 digits." />
                    <x-ui.input type="tel" name="phone" id="org-phone" label="Phone" maxlength="40" />
                    <x-ui.input type="email" name="email" id="org-email" label="E-mail" maxlength="120" />
                    <x-ui.input name="website" id="org-website" label="Website" maxlength="150" hint="For example www.mybar.rw." />
                    <x-ui.input name="address" id="org-address" label="Address" maxlength="250" hint="Street, sector, district." />
                    <x-ui.input name="receipt_note" id="org-receipt-note" label="Last line of a receipt" maxlength="200" hint="Empty: “Thank you!”" />
                    <div class="ub-form-actions"><x-ui.button type="submit" variant="primary" icon="check">Save details</x-ui.button></div>
                </form>
            </x-ui.card>

            <x-ui.card title="Logo" description="Printed at the top of receipts and documents. PNG, JPG or WebP, at most 2 MB.">
                <div class="ub-stack ub-stack--sm" data-org-logo>
                    <p class="ub-muted" data-org-logo-empty hidden>No logo yet: documents show the business name only.</p>
                    <span class="ub-org-logo" data-org-logo-frame hidden><img alt="The current logo" data-org-logo-image></span>
                    <x-ui.field id="org-logo-file" label="Choose a picture">
                        <input type="file" id="org-logo-file" class="ub-input" accept="image/png,image/jpeg,image/webp" data-org-logo-file>
                    </x-ui.field>
                    <p class="ub-field__error" id="org-logo-error" role="alert" data-org-logo-error hidden></p>
                    <div class="ub-form-actions"><x-ui.button icon="trash-2" data-org-logo-remove hidden>Remove logo</x-ui.button></div>
                </div>
            </x-ui.card>

            <x-ui.card title="Account">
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
