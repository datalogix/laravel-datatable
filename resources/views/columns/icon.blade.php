@if (($name = $column->getIcon($original, $row)) !== null)
    <tk:icon
        :$name
        class="{{ $column->getIconClass($original, $row) }}"
        :aria-label="strip_tags((string) $column->displayValue($value))"
    />
@endif
