@php
    // As slot text: a label would go through __(), translating the row's data (a "Delete" status).
    $text = $column->displayValue($value);
@endphp
@if (! blank($text))
    <tk:badge :color="$column->color($value, $row)">{{ $text }}</tk:badge>
@endif
