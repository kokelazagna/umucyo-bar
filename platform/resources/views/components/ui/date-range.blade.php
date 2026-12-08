@props(['fromName' => 'from', 'toName' => 'to', 'from' => null, 'to' => null, 'presets' => true, 'legend' => 'Period', 'error' => null])
{{-- Native date inputs plus presets. Preset dates come from the server (Africa/Kigali), never computed in JS. --}}
@php
    $today = now()->startOfDay();
    $choices = [
        'today' => ['Today', $today, $today],
        'yesterday' => ['Yesterday', $today->copy()->subDay(), $today->copy()->subDay()],
        'this_week' => ['This week', $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY), $today],
        'this_month' => ['This month', $today->copy()->startOfMonth(), $today],
    ];
    $base = 'f-'.$fromName;
@endphp
<fieldset {{ $attributes->class(['ub-fieldset', 'ub-date-range']) }} data-ub-date-range @if ($error) aria-describedby="{{ $base }}-error" @endif>
    <legend class="ub-fieldset__legend">{{ $legend }}</legend>
    @if ($presets)
        <div class="ub-date-range__presets" role="group" aria-label="Quick periods">
            @foreach ($choices as $key => [$text, $start, $end])
                <x-ui.button size="sm" variant="tertiary" data-from="{{ $start->format('Y-m-d') }}" data-to="{{ $end->format('Y-m-d') }}"
                    aria-pressed="{{ $from === $start->format('Y-m-d') && $to === $end->format('Y-m-d') ? 'true' : 'false' }}">{{ $text }}</x-ui.button>
            @endforeach
        </div>
    @endif
    <x-ui.input type="date" :name="$fromName" label="From" :value="$from" />
    <x-ui.input type="date" :name="$toName" label="To" :value="$to" />
    @if ($error)<p class="ub-field__error" id="{{ $base }}-error"><x-ui.icon name="circle-alert" size="sm" /> <span>{{ $error }}</span></p>@endif
</fieldset>
