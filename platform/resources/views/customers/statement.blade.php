{{--
    F4c printable customer statement (A4), P-026 Option A. GET customers/{id}/statement?from&to: the
    opening balance before the period, every credit sale (debit) and payment (credit) with the running
    balance, the closing balance and the current debt. Always light, no shell; ?print=1 prints once filled.
--}}
<x-layouts.print title="Customer statement" :organization="$shell['organization']['name'] ?? null">
    <x-slot:head>@vite('resources/js/pages/customers.js')</x-slot:head>

    <article class="ub-invoice" data-ub-customer-statement="{{ $customer->id }}">
        <form class="ub-statement-period ub-no-print" data-statement-form aria-label="Statement period">
            <x-ui.input type="date" name="from" id="statement-from" label="From" />
            <x-ui.input type="date" name="to" id="statement-to" label="To" />
            <x-ui.button type="submit">Show</x-ui.button>
            <x-ui.button type="reset" variant="tertiary">Whole history</x-ui.button>
        </form>
        <p class="ub-muted ub-no-print" data-invoice-loading>Loading the statement…</p>
        <p class="ub-alert ub-alert--danger" role="alert" data-invoice-error hidden>The statement could not be loaded. Check the connection and reload the page.</p>

        <div data-invoice-body hidden>
            <div class="ub-invoice__top">
                <section class="ub-invoice__party" aria-labelledby="statement-customer">
                    <h2 id="statement-customer" class="ub-invoice__label">Customer</h2>
                    <p class="ub-invoice__name" data-field="customer"></p>
                    <p class="ub-num" data-field="phone"></p>
                    <p data-field="address"></p>
                </section>
                <section class="ub-invoice__party" aria-labelledby="statement-business">
                    <h2 id="statement-business" class="ub-invoice__label">From</h2>
                    <p class="ub-invoice__name">{{ $shell['organization']['name'] ?? '' }}</p>
                </section>
                <dl class="ub-invoice__meta ub-num">
                    <div><dt>Customer code</dt><dd data-field="code"></dd></div>
                    <div><dt>Period</dt><dd data-field="period"></dd></div>
                    <div><dt>Credit limit</dt><dd data-field="limit"></dd></div>
                </dl>
            </div>

            <div class="ub-invoice__scroll" role="region" aria-label="Statement lines" tabindex="0">
                <table class="ub-invoice__items ub-statement">
                    <caption class="ub-visually-hidden">Statement</caption>
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Description</th>
                            <th scope="col" class="ub-num">Credit sale</th>
                            <th scope="col" class="ub-num">Payment</th>
                            <th scope="col" class="ub-num">Balance</th>
                        </tr>
                    </thead>
                    <tbody data-statement-lines></tbody>
                </table>
            </div>

            <div class="ub-invoice__bottom">
                <div class="ub-invoice__notes">
                    <p class="ub-alert ub-alert--warning" data-statement-mismatch hidden></p>
                </div>
                <dl class="ub-invoice__totals ub-num">
                    <div><dt>Opening balance</dt><dd data-field="opening"></dd></div>
                    <div><dt>Closing balance</dt><dd data-field="closing"></dd></div>
                    <div class="ub-invoice__due"><dt>Owed today</dt><dd data-field="owed"></dd></div>
                </dl>
            </div>
            <p class="ub-invoice__foot">Amounts in Rwandan francs (RWF). Credit sales add to the balance; payments reduce it. Records are kept in Umucyo Bar and never deleted.</p>
        </div>

        <div class="ub-row ub-no-print ub-invoice__actions">
            <x-ui.button variant="primary" icon="printer" data-invoice-print>Print</x-ui.button>
            <x-ui.button href="{{ route('web.customers.show', $customer->id) }}">Back to the customer</x-ui.button>
        </div>
    </article>

    <template id="statement-line">
        <tr>
            <td class="ub-num ub-nowrap" data-field="date"></td>
            <td><span class="ub-invoice__item" data-field="type"></span><span class="ub-muted ub-invoice__sub" data-field="ref"></span></td>
            <td class="ub-num" data-field="debit"></td>
            <td class="ub-num" data-field="credit"></td>
            <td class="ub-num" data-field="balance"></td>
        </tr>
    </template>
</x-layouts.print>
