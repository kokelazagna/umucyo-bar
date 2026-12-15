{{-- D-120: platform settings over GET/PUT platform/settings: the seller on invoices, the set-up fee and the due days. --}}
@php($s = app(\App\Support\Billing\PlatformSettings::class)->all())
<x-layouts.platform title="Settings">
    <x-ui.page-header title="Settings" description="Your business details and what new invoices use." />

    <form class="ub-stack" data-ub-api="PUT platform/settings" data-ub-success="toast" data-ub-message="Settings saved." novalidate>
        <x-ui.form-alert />
        <div class="ub-platform-grid ub-platform-grid--2">
            <x-ui.card title="Business details" description="Printed as the seller on every invoice, also when you print an older one again.">
                <div class="ub-stack">
                    <x-ui.input name="seller_name" label="Business name" :value="$s['seller_name']" maxlength="120" :required="true" />
                    <x-ui.input name="seller_address" label="Address" :value="$s['seller_address']" maxlength="180" />
                    <x-ui.input type="tel" name="seller_phone" label="Phone" :value="$s['seller_phone']" maxlength="30" />
                    <x-ui.input type="email" name="seller_email" label="E-mail" :value="$s['seller_email']" maxlength="120" />
                    <x-ui.input name="seller_tin" label="TIN" :value="$s['seller_tin']" inputmode="numeric" maxlength="9" hint="9 digits. Empty: not printed." />
                </div>
            </x-ui.card>
            <x-ui.card title="New invoices" description="Invoices already issued keep their amounts and dates.">
                <div class="ub-stack">
                    <x-ui.input type="number" name="setup_fee" label="Set-up fee (RWF)" :value="$s['setup_fee']" min="0" step="1" :required="true" hint="Offered once per organization." />
                    <x-ui.input type="number" name="due_days" label="Days until due" :value="$s['due_days']" min="1" max="90" step="1" :required="true" />
                    <x-ui.key-value>
                        <dt>Currency</dt><dd>{{ config('billing.currency') }}</dd>
                        <dt>VAT</dt><dd>{{ config('billing.vat_note') }}</dd>
                        <dt>Plan prices</dt><dd><a class="ub-link" href="{{ route('web.platform.plans') }}">Change on the Plans page</a></dd>
                    </x-ui.key-value>
                </div>
            </x-ui.card>
        </div>
        <div class="ub-form-actions"><x-ui.button type="submit" variant="primary">Save settings</x-ui.button></div>
    </form>
</x-layouts.platform>
