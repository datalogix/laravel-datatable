@php $url = $column->resolveUrl($value, $row); @endphp
@if ($url !== null)
    <tk:link
        href="{{ $url }}"
        @if ($column->getTarget()) target="{{ $column->getTarget() }}" @endif
    >{{ $value }}</tk:link>
@else
    {{ $value }}
@endif
