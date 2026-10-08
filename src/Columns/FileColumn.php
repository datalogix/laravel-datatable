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

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function url(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://', '//'])) {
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
        if (blank($value)) {
            return null;
        }

        return basename(parse_url($value, PHP_URL_PATH) ?: $value);
    }

    public function size(mixed $value): ?string
    {
        if (blank($value) || Str::startsWith($value, ['http://', 'https://', '//', 'data:'])) {
            return null;
        }

        try {
            return Number::fileSize(Storage::disk($this->disk)->size($value));
        } catch (Throwable) {
            return null;
        }
    }

    public function icon(mixed $value): string
    {
        $extension = Str::lower(pathinfo((string) $value, PATHINFO_EXTENSION));

        foreach (static::ICONS_BY_EXTENSION as $type => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return "ph:file-{$type}";
            }
        }

        return 'ph:file';
    }
}
