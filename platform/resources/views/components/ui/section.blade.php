@props(['title', 'description' => null, 'level' => 2, 'id' => null])
@php($id ??= 'sec-'.\Illuminate\Support\Str::slug($title))
<section {{ $attributes->class('ub-section') }} aria-labelledby="{{ $id }}">
    <div class="ub-section__head">
        <div>
            <h{{ $level }} id="{{ $id }}">{{ $title }}</h{{ $level }}>
            @if ($description)<p class="ub-section__desc">{{ $description }}</p>@endif
        </div>
        @isset($actions)<div class="ub-row">{{ $actions }}</div>@endisset
    </div>
    {{ $slot }}
</section>
