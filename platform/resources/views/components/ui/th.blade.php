@props(['sort' => null, 'direction' => null, 'href' => null, 'numeric' => false])
{{-- Column header. With href it is a sort link; direction (asc/desc) sets aria-sort. --}}
<th scope="col" {{ $attributes->class(['ub-num' => $numeric]) }} @if ($direction) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
    @if ($href)
        <a href="{{ $href }}" class="ub-table__sort">{{ $slot }}<x-ui.icon :name="$direction === 'asc' ? 'arrow-up' : ($direction === 'desc' ? 'arrow-down' : 'arrow-up-down')" size="sm" /></a>
    @else
        {{ $slot }}
    @endif
</th>
