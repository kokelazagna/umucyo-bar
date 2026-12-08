@props(['items' => []])
{{-- items: label => value (escaped). Use the slot for custom <dt>/<dd> pairs. --}}
<dl {{ $attributes->class('ub-kv') }}>
    @foreach ($items as $term => $detail)
        <dt>{{ $term }}</dt><dd>{{ $detail }}</dd>
    @endforeach
    {{ $slot }}
</dl>
