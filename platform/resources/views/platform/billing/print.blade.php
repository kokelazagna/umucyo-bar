{{--
    D-115 step C: printable invoice (A4), rendered on the server from PlatformBillingController::detail(),
    so it prints exactly what is stored. Always light, no shell. VAT not applicable (D-115).
--}}
@php
    use App\Support\View\Format;
    $seller = [];
    foreach (app(\App\Support\Billing\PlatformSettings::class)->all() as $key => $value) {
        $seller[str_replace('seller_', '', $key)] = $value;
    }
    $methods = ['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank transfer', 'card' => 'Card'];
    $status = $inv['status'] === 'void' ? 'Void' : ($inv['status'] === 'paid' ? 'Paid' : ($inv['overdue'] ? 'Overdue' : 'Unpaid'));
@endphp
<x-layouts.print :title="'Invoice '.$inv['number']">
    <x-slot:head>@vite('resources/js/pages/platform-billing.js')</x-slot:head>

    <article class="ub-invoice" data-platform-invoice-print>
        @if ($inv['status'] === 'void')<p class="ub-invoice__stamp">Void</p>@endif

        <div class="ub-invoice__top">
            <section class="ub-invoice__party" aria-labelledby="invoice-seller">
                <h2 id="invoice-seller" class="ub-invoice__label">From</h2>
                <p class="ub-invoice__name">{{ $seller['name'] }}</p>
                @if ($seller['address'])<p>{{ $seller['address'] }}</p>@endif
                @if ($seller['phone'])<p class="ub-num">{{ $seller['phone'] }}</p>@endif
                @if ($seller['email'])<p>{{ $seller['email'] }}</p>@endif
                @if ($seller['tin'])<p class="ub-num">TIN {{ $seller['tin'] }}</p>@endif
            </section>
            <section class="ub-invoice__party" aria-labelledby="invoice-buyer">
                <h2 id="invoice-buyer" class="ub-invoice__label">Billed to</h2>
                <p class="ub-invoice__name">{{ $inv['organization']['name'] }}</p>
                <p class="ub-muted">{{ $inv['organization']['slug'] }}</p>
            </section>
            <dl class="ub-invoice__meta ub-num">
                <div><dt>Invoice no.</dt><dd>{{ $inv['number'] }}</dd></div>
                <div><dt>Issued</dt><dd>{{ Format::date($inv['issue_date']) }}</dd></div>
                <div><dt>Due</dt><dd>{{ Format::date($inv['due_date']) }}</dd></div>
                <div><dt>Status</dt><dd>{{ $status }}</dd></div>
            </dl>
        </div>

        <div class="ub-invoice__scroll" role="region" aria-label="Invoice lines" tabindex="0">
            <table class="ub-invoice__items">
                <caption class="ub-visually-hidden">Lines</caption>
                <thead>
                    <tr>
                        <th scope="col" class="ub-invoice__no">#</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="ub-num">Quantity</th>
                        <th scope="col" class="ub-num">Price</th>
                        <th scope="col" class="ub-num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($inv['lines'] as $line)
                        <tr>
                            <td class="ub-invoice__no">{{ $loop->iteration }}</td>
                            <td>{{ $line['description'] }}</td>
                            <td class="ub-num">{{ Format::number($line['quantity']) }}</td>
                            <td class="ub-num">{{ Format::money($line['unit_price']) }}</td>
                            <td class="ub-num">{{ Format::money($line['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="ub-invoice__bottom">
            <div class="ub-invoice__notes">
                @if ($inv['notes'])
                    <h2 class="ub-invoice__label">Notes</h2>
                    <p>{{ $inv['notes'] }}</p>
                @endif
                @if ($inv['status'] === 'void')
                    <h2 class="ub-invoice__label">Voided</h2>
                    <p>{{ $inv['void_reason'] }}</p>
                @endif
                @php($payments = collect($inv['payments'])->where('status', 'recorded'))
                @if ($payments->isNotEmpty())
                    <h2 class="ub-invoice__label">Payments received</h2>
                    @foreach ($payments as $p)
                        <p class="ub-num">{{ Format::date($p['paid_on']) }} · {{ $methods[$p['method']] ?? $p['method'] }}@if ($p['reference']) · {{ $p['reference'] }}@endif · {{ Format::money($p['amount']) }}</p>
                    @endforeach
                @endif
            </div>
            <dl class="ub-invoice__totals ub-num">
                <div class="ub-invoice__total"><dt>Total</dt><dd>{{ Format::money($inv['total']) }}</dd></div>
                <div><dt>Amount paid</dt><dd>{{ Format::money($inv['paid']) }}</dd></div>
                <div class="ub-invoice__due"><dt>Balance due</dt><dd>{{ Format::money($inv['balance']) }}</dd></div>
            </dl>
        </div>

        <p class="ub-invoice__foot">Amounts in Rwandan francs (RWF). {{ $inv['vat_note'] }} Pay by Mobile Money or bank transfer and quote the invoice number.</p>

        <div class="ub-row ub-no-print ub-invoice__actions">
            <x-ui.button variant="primary" icon="printer" data-print-now>Print</x-ui.button>
            <x-ui.button href="{{ route('web.platform.billing.invoice', $inv['id']) }}">Back to the invoice</x-ui.button>
        </div>
    </article>
</x-layouts.print>
