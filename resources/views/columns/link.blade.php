@php
    $text = $column->displayValue($value);
    // A link with no text would be an invisible, still focusable, element.
    $url = blank($text) ? null : $column->resolveUrl($column->value($row), $row);
@endphp
@if ($url !== null)
    <tk:link
        href="{{ $url }}"
        @if ($column->getTarget()) target="{{ $column->getTarget() }}" @endif
    >{{ $text }}</tk:link>
@else
    {{ $text }}
@endif
