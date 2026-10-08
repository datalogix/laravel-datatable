@if (($name = $column->icon($value, $row)) !== null)
    <tk:icon
        :$name
        class="{{ $column->color($value, $row) }}"
    />
@endif
