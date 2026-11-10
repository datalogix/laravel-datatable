@php
    // As slot text: a label would go through __(), translating the row's data (a "Delete" status).
    $text = is_array($value) ? implode(', ', array_map(Illuminate\Support\enum_value(...), $value)) : Illuminate\Support\enum_value($value);
@endphp
@if (! blank($text))
    <tk:badge :color="$column->color($value, $row)">{{ $text }}</tk:badge>
@endif
