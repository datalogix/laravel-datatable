@php $url = $column->resolveUrl($column->value($row), $row); @endphp
@if ($url !== null)
    <tk:link
        href="{{ $url }}"
        @if ($column->getTarget()) target="{{ $column->getTarget() }}" @endif
    >{{ $value }}</tk:link>
@else
    {{ $value }}
@endif
