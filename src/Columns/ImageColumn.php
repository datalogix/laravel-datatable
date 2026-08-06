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

    public function url(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://', '//', 'data:'])) {
            return $value;
        }

        return Storage::disk($this->disk)->url($value);
    }
}
