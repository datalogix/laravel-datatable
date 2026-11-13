@if (($name = $column->icon($value, $row)) !== null)
    <tk:icon
        :$name
        class="{{ $column->color($value, $row) }}"
        :aria-label="strip_tags((string) $column->displayValue($value))"
    />
@endif
