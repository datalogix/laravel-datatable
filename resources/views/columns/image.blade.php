@if ($url = $column->resolveUrl($value))
    <img
        src="{{ $url }}"
        alt="{{ __($column->getLabel()) }}"
        class="{{ $column->getSize() }} rounded object-cover"
    />
@endif
