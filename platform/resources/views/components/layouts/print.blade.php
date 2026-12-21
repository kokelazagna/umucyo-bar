@props(['title', 'organization' => null, 'printedAt' => null])
{{-- The signed-in bar's own details (D-143): the model is scoped to the session's organization. --}}
@php($profile = $organization ? \App\Models\OrganizationProfile::query()->first() : null)
{{-- Receipts and report print-outs: always light, no shell, no toasts. A bar's document carries the bar's name; the
     software is one small line below. Without an organization (our own invoices) it carries the ServeGrid logo. --}}
<x-layouts.base :title="$title" theme="light" :fixed-theme="true" :title-suffix="$organization">
    @isset($head)
        <x-slot:head>{{ $head }}</x-slot:head>
    @endisset
    <main id="main" class="ub-print">
        <header class="ub-print__header">
            <div>
                @if ($organization)
                    @if ($profile?->logo)<img class="ub-print__logo" src="{{ $profile->logoUri() }}" alt="">@endif
                    <p class="ub-print__business">{{ $organization }}</p>
                    @foreach (['legal_name', 'address', 'phone', 'email', 'website'] as $field)
                        @if ($profile?->{$field})<p class="ub-print__contact">{{ $profile->{$field} }}</p>@endif
                    @endforeach
                    @if ($profile?->tin)<p class="ub-print__contact">TIN {{ $profile->tin }}</p>@endif
                @else<x-ui.logo variant="ink" :endorsed="true" />@endif
            </div>
            <div class="ub-num">
                <h1>{{ $title }}</h1>
                <p class="ub-muted">Printed {{ \App\Support\View\Format::dateTime($printedAt ?? now()) }}</p>
            </div>
        </header>
        {{ $slot }}
        @if ($organization)<p class="ub-print__by">Printed with {{ config('product.name') }}</p>@endif
    </main>
</x-layouts.base>
