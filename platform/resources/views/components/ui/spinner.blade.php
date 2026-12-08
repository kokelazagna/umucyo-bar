@props(['size' => 'md', 'label' => 'Loading'])
<span {{ $attributes->class(['ub-spinner', 'ub-spinner--'.$size => $size !== 'md']) }} role="status"><span class="ub-visually-hidden">{{ $label }}</span></span>
