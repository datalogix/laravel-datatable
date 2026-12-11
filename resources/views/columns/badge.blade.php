@php
    // As slot text: a label would go through __(), translating the row's data (a "Delete" status).
    $text = $column->displayValue($value);
@endphp
@if (! blank($text) && $column->isDot())
    {{-- A dot has no slot: its text is the tooltip and the accessible name. --}}
    <tk:badge
        dot
        :pulse="$column->isPulse()"
        :color="$column->getColor($original, $row)"
        :size="$column->getSize()"
        :label="strip_tags((string) $text)"
    />
@elseif (! blank($text))
    <tk:badge
        :color="$column->getColor($original, $row)"
        :icon="$column->getIcon($original, $row)"
        :size="$column->getSize()"
        :solid="$column->isSolid()"
        :rounded="$column->isRounded()"
    >{{ $text }}</tk:badge>
@endif
