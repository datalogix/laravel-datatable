<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithDisk;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

class FileColumn extends Column
{
    use InteractsWithDisk;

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

    protected bool $showSize = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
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

    public function isSizeShown(): bool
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
        return $this->paths($value);
    }

    /**
     * The link to one file. $row is the row it is on, for a subclass whose link depends on it.
     */
    public function resolveUrl(mixed $value, mixed $row = null): ?string
    {
        return $this->diskUrl($value, ['http://', 'https://', '//']);
    }

    public function filename(mixed $value): ?string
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
        $extension = Str::lower(pathinfo($this->filename($value) ?? '', PATHINFO_EXTENSION));

        foreach (static::ICONS_BY_EXTENSION as $type => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return "ph:file-{$type}";
            }
        }

        return 'ph:file';
    }
}
