{{-- One product picture in both themes; the theme of the page decides which one is shown (and downloaded). --}}
@foreach (['light', 'dark'] as $scheme)
    <img class="lp-shot lp-shot--{{ $scheme }} {{ $class ?? '' }}" src="{{ asset('landing/'.$name.'-'.$scheme.'.webp') }}" width="{{ $w }}" height="{{ $h }}" loading="lazy" decoding="async" alt="{{ $alt }}">
@endforeach
