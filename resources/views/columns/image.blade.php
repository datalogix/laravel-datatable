@if ($images = $column->images($value))
    <div class="flex flex-wrap gap-1">
        @foreach ($images as $image)
            @if ($url = $column->resolveUrl($image, $row))
                <img
                    src="{{ $url }}"
                    alt="{{ __($column->getLabel()) }}"
                    class="{{ $column->getSize() }} rounded object-cover"
                />
            @endif
        @endforeach
    </div>
@endif
