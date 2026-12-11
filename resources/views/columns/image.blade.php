@if ($images = $column->getImages($value))
    <div class="flex flex-wrap gap-1">
        @foreach ($images as $image)
            @if ($url = $column->getUrl($image, $row))
                <img
                    src="{{ $url }}"
                    alt="{{ __($column->getLabel()) }}"
                    class="{{ $column->getClasses() }} rounded object-cover"
                    loading="lazy"
                />
            @endif
        @endforeach
    </div>
@endif
