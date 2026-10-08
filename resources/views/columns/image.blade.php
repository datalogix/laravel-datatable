@if ($url = $column->url($value))
    <img
        src="{{ $url }}"
        alt="{{ $column->label() }}"
        class="{{ $column->getSize() }} rounded object-cover"
    />
@endif
