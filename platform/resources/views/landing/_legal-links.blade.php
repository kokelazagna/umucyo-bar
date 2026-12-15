{{-- Only texts that may be shown: online, one with open points is hidden. --}}
@foreach (\App\Support\Landing\LegalText::TITLES as $legal => $title)@if (\App\Support\Landing\LegalText::available($legal))<a href="{{ route('legal', $legal) }}">{{ $title }}</a>@endif @endforeach
