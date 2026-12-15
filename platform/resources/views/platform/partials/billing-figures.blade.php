{{-- D-115: outstanding and overdue now, invoiced and collected in the period (summary of GET platform/invoices). --}}
<div class="ub-platform-summary ub-platform-summary--4" aria-live="polite">
    @foreach ([
        'outstanding' => ['Outstanding', 'wallet'],
        'overdue' => ['Overdue', 'circle-alert'],
        'invoiced' => ['Invoiced in the period', 'receipt'],
        'collected' => ['Collected in the period', 'banknote'],
    ] as $key => [$label, $icon])
        <div class="ub-card ub-floor-stat">
            <span class="ub-floor-stat__icon"><x-ui.icon :name="$icon" /></span>
            <div>
                <p class="ub-floor-stat__label">{{ $label }}</p>
                <p class="ub-floor-stat__value ub-num" data-billing-stat="{{ $key }}">–</p>
                <p class="ub-muted ub-platform-stats__note" data-billing-note="{{ $key }}"></p>
            </div>
        </div>
    @endforeach
</div>
