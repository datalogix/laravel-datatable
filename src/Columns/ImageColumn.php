<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithDisk;

class ImageColumn extends Column
{
    use InteractsWithDisk;

    protected string $classes = 'h-16 w-16';

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * The image's CSS classes, its size above all ('h-10 w-10'): literal Tailwind classes, for the build to find.
     */
    public function classes(string $classes): static
    {
        $this->classes = $classes;

        return $this;
    }

    public function getClasses(): string
    {
        return $this->classes;
    }

    /**
     * The images of a value: one path or URL, or a list of them (an array cast), like a FileColumn's files.
     *
     * @return array<int, string>
     */
    public function getImages(mixed $value): array
    {
        return $this->paths($value);
    }

    /**
     * The URL of one image. $row is the row it is on, for a subclass whose URL depends on it.
     */
    public function getUrl(mixed $value, mixed $row = null): ?string
    {
        return $this->diskUrl($value, ['http://', 'https://', '//', 'data:image/']);
    }
}
