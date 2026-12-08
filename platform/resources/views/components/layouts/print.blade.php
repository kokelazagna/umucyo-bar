@props(['title', 'organization' => null, 'printedAt' => null])
{{-- Receipts and report print-outs: always light, no shell, no toasts. --}}
<x-layouts.base :title="$title" theme="light">
    <main id="main" class="ub-print">
        <header class="ub-print__header">
            <div>
                <x-ui.logo variant="ink" />
                @if ($organization)<p class="ub-muted">{{ $organization }}</p>@endif
            </div>
            <div class="ub-num">
                <h1>{{ $title }}</h1>
                <p class="ub-muted">Printed {{ \App\Support\Format::dateTime($printedAt ?? now()) }}</p>
            </div>
        </header>
        {{ $slot }}
    </main>
</x-layouts.base>
