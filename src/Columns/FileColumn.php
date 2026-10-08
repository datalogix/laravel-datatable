<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

class FileColumn extends Column
{
    protected const ICONS_BY_EXTENSION = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp'],
        'video' => ['mp4', 'mov', 'avi', 'mkv', 'webm'],
        'audio' => ['mp3', 'wav', 'ogg', 'flac'],
        'pdf' => ['pdf'],
        'doc' => ['doc', 'docx', 'odt'],
        'xls' => ['xls', 'xlsx', 'ods'],
        'ppt' => ['ppt', 'pptx', 'odp'],
        'archive' => ['zip', 'rar', '7z', 'tar', 'gz'],
        'csv' => ['csv'],
        'text' => ['txt', 'md'],
    ];

    protected string $disk = 'public';

    protected bool $showSize = false;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * Shows each file's size next to its name. Off by default: it asks the disk for every row on every render,
     * one request per file on S3.
     */
    public function showSize(bool $showSize = true): static
    {
        $this->showSize = $showSize;

        return $this;
    }

    public function showsSize(): bool
    {
        return $this->showSize;
    }

    /**
     * The files of a value: one path, or a list of them (an array cast).
     *
     * @return array<int, string>
     */
    public function files(mixed $value): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            static fn (mixed $file): bool => is_string($file) && ! blank($file),
        ));
    }

    /**
     * The link to one file. $row is the row it is on, for a subclass whose link depends on it.
     */
    public function resolveUrl(mixed $value, mixed $row = null): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        // Schemes are case-insensitive: HTTPS:// is no path on the disk either.
        if (Str::startsWith(strtolower($value), ['http://', 'https://', '//'])) {
            return $value;
        }

        // A data: URL in a link can carry a whole HTML page; browsers block opening it directly, but
        // nothing here needs one.
        if (Str::startsWith(strtolower($value), 'data:')) {
            return null;
        }

        return Storage::disk($this->disk)->url($value);
    }

    public function filename(mixed $value): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        return basename(parse_url($value, PHP_URL_PATH) ?: $value);
    }

    /**
     * The file's size, readable ("2 KB"), or null when it isn't a stored file (a URL, nothing, a missing file).
     */
    public function fileSize(mixed $value): ?string
    {
        if (! is_string($value) || blank($value) || Str::startsWith(strtolower($value), ['http://', 'https://', '//', 'data:'])) {
            return null;
        }

        try {
            return Number::fileSize(Storage::disk($this->disk)->size($value));
        } catch (Throwable) {
            return null;
        }
    }

    public function resolveIcon(mixed $value): string
    {
        $extension = Str::lower(pathinfo(is_string($value) ? $value : '', PATHINFO_EXTENSION));

        foreach (static::ICONS_BY_EXTENSION as $type => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return "ph:file-{$type}";
            }
        }

        return 'ph:file';
    }
}
