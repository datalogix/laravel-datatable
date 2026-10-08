<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageColumn extends Column
{
    protected string $disk = 'public';

    protected string $size = 'h-16 w-16';

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function size(string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    /**
     * The images of a value: one path or URL, or a list of them (an array cast), like a FileColumn's files.
     *
     * @return array<int, string>
     */
    public function images(mixed $value): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            static fn (mixed $image): bool => is_string($image) && ! blank($image),
        ));
    }

    /**
     * The URL of one image. $row is the row it is on, for a subclass whose URL depends on it.
     */
    public function resolveUrl(mixed $value, mixed $row = null): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        // Schemes are case-insensitive: HTTPS:// is no path on the disk either.
        if (Str::startsWith(strtolower($value), ['http://', 'https://', '//', 'data:image/'])) {
            return $value;
        }

        // Any other data: URL isn't an image: resolving it as a path on the disk would make no sense either.
        if (Str::startsWith(strtolower($value), 'data:')) {
            return null;
        }

        return Storage::disk($this->disk)->url($value);
    }
}
