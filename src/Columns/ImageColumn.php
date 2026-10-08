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

    public function resolveUrl(mixed $value): ?string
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
