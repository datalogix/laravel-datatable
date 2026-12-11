<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithDisk;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use TALLKit\TALLKit;
use Throwable;

class FileColumn extends Column
{
    use InteractsWithDisk;

    protected bool $withSize = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * Shows each file's size next to its name. Off by default: it asks the disk for every row on every render,
     * one request per file on S3.
     */
    public function withSize(bool $withSize = true): static
    {
        $this->withSize = $withSize;

        return $this;
    }

    public function hasSize(): bool
    {
        return $this->withSize;
    }

    /**
     * The files of a value: one path, or a list of them (an array cast).
     *
     * @return array<int, string>
     */
    public function getFiles(mixed $value): array
    {
        return $this->paths($value);
    }

    /**
     * The link to one file. $row is the row it is on, for a subclass whose link depends on it.
     */
    public function getUrl(mixed $value, mixed $row = null): ?string
    {
        return $this->diskUrl($value, ['http://', 'https://', '//']);
    }

    public function getFilename(mixed $value): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        // A URL's path is encoded ("Relat%C3%B3rio%20final.pdf") and may end in ?query or #fragment; a path on
        // the disk is the file's own name, "#" and "?" included.
        return Str::startsWith(strtolower($value), ['http://', 'https://', '//'])
            ? rawurldecode(basename(parse_url($value, PHP_URL_PATH) ?: $value))
            : basename($value);
    }

    /**
     * The file's size, readable ("2 KB"), or null when it isn't a stored file (a URL, nothing, a missing file).
     */
    public function getFileSize(mixed $value): ?string
    {
        if (! is_string($value) || blank($value) || Str::startsWith(strtolower($value), ['http://', 'https://', '//', 'data:'])) {
            return null;
        }

        try {
            return app(TALLKit::class)->formatFileSize(Storage::disk($this->disk)->size($value));
        } catch (Throwable) {
            return null;
        }
    }

    public function getIcon(mixed $value): string
    {
        return app(TALLKit::class)->fileIcon($this->getFilename($value));
    }
}
