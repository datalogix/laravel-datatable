<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithDisk;

class ImageColumn extends Column
{
    use InteractsWithDisk;

    protected string $size = 'h-16 w-16';

    protected function defaultView(): ?string
    {
        return $this->resolveView();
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
        return $this->paths($value);
    }

    /**
     * The URL of one image. $row is the row it is on, for a subclass whose URL depends on it.
     */
    public function resolveUrl(mixed $value, mixed $row = null): ?string
    {
        return $this->diskUrl($value, ['http://', 'https://', '//', 'data:image/']);
    }
}
