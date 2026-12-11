<?php

namespace Datalogix\DataTable\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait InteractsWithDisk
{
    protected string $disk = 'public';

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * The paths of a value: one path or URL, or a list of them (an array cast).
     *
     * @return array<int, string>
     */
    protected function paths(mixed $value): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            static fn (mixed $path): bool => is_string($path) && ! blank($path),
        ));
    }

    /**
     * The URL of a path on the disk. A value starting with one of $urlPrefixes is already a URL and is kept;
     * any other data: URL is null: a data: link can carry a whole HTML page, and it is no path on the disk either.
     *
     * @param  array<int, string>  $urlPrefixes  Lowercase: schemes are case-insensitive (HTTPS:// is a URL too).
     */
    protected function diskUrl(mixed $value, array $urlPrefixes): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        if (Str::startsWith(strtolower($value), $urlPrefixes)) {
            return $value;
        }

        if (Str::startsWith(strtolower($value), 'data:')) {
            return null;
        }

        return Storage::disk($this->disk)->url($value);
    }
}
