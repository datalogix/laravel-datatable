@php
    $text = $column->displayValue($value);
    // A link with no text would be an invisible, still focusable, element.
    $url = blank($text) ? null : $column->getUrl($column->value($row), $row);
@endphp
@if ($url !== null)
    <tk:link href="{{ $url }}" :external="$column->isExternal()">{{ $text }}</tk:link>
@else
    {{ $text }}
@endif
