@props(['title' => null, 'description' => null, 'level' => 2, 'flush' => false])
{{-- Header (title, description, actions slot), body, optional footer slot. flush = body without padding (tables). --}}
<section {{ $attributes->class('ub-card') }}>
    @if ($title || isset($actions))
        <div class="ub-card__header">
            <div>
                @if ($title)<h{{ $level }} class="ub-card__title">{{ $title }}</h{{ $level }}>@endif
                @if ($description)<p class="ub-card__desc">{{ $description }}</p>@endif
            </div>
            @isset($actions)<div class="ub-row">{{ $actions }}</div>@endisset
        </div>
    @endif
    <div @class(['ub-card__body', 'ub-card__body--flush' => $flush])>{{ $slot }}</div>
    @isset($footer)<div class="ub-card__footer">{{ $footer }}</div>@endisset
</section>
