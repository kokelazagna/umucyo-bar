{{-- D-115: New invoice dialog (POST platform/invoices). The total shown is a preview; the server computes it. --}}
@php($billing = app(\App\Support\Billing\PlatformSettings::class)->all())
<x-ui.modal id="invoice-new" title="New invoice" size="lg">
    <form class="ub-stack" data-ub-api="POST platform/invoices" data-ub-success="event" data-invoice-form data-setup-fee="{{ $billing['setup_fee'] }}" novalidate>
        <x-ui.form-alert />
        <x-ui.select name="organization_id" id="invoice-org" label="Organization" :required="true" :options="[]" placeholder="Choose an organization" data-invoice-orgs />
        <div class="ub-form-grid ub-form-grid--2">
            <x-ui.select name="plan_id" id="invoice-plan" label="Plan" :options="[]" placeholder="No plan line (set-up fee only)" data-invoice-plans />
            <x-ui.select name="period" id="invoice-period" label="Period" :options="['month' => 'One month', 'year' => 'One year']" />
        </div>
        <div class="ub-form-grid ub-form-grid--2">
            <x-ui.input type="date" name="period_start" id="invoice-start" label="Period starts" hint="Empty: the day after the paid period, or today." data-invoice-start />
            <x-ui.input type="date" name="due_date" id="invoice-due" label="Due date" hint="Empty: in {{ $billing['due_days'] }} days." />
        </div>
        <x-ui.checkbox name="setup_fee" id="invoice-setup" label="Add the set-up and training fee ({{ number_format($billing['setup_fee']) }} RWF, once per organization)" />
        <x-ui.textarea name="notes" id="invoice-notes" label="Note on the invoice" :rows="2" maxlength="255" />
        <p class="ub-invoice-preview" aria-live="polite"><span class="ub-muted">Total</span> <strong class="ub-num" data-invoice-preview>0 RWF</strong> <span class="ub-muted">· {{ config('billing.vat_note') }}</span></p>
        <div class="ub-form-actions">
            <x-ui.button data-ub-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="check">Issue invoice</x-ui.button>
        </div>
    </form>
</x-ui.modal>
