@props(['variant' => 'neutral', 'dot' => false])
{{-- Status label: the text carries the meaning; colour only reinforces it. --}}
<span {{ $attributes->class(['ub-badge', 'ub-badge--'.$variant => $variant !== 'neutral']) }}>@if ($dot)<span class="ub-badge__dot" aria-hidden="true"></span>@endif{{ $slot }}</span>
