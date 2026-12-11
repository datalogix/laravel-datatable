<?php

namespace Datalogix\DataTable\Columns;

use Closure;

class BadgeColumn extends Column
{
    protected null|array|Closure $colors = null;

    protected null|array|Closure $icons = null;

    protected ?string $size = null;

    protected bool $solid = false;

    protected bool $rounded = false;

    protected bool $dot = false;

    protected bool $pulse = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function colors(null|array|Closure $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    public function getColor(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->colors, 'color', $value, $row);
    }

    /**
     * An icon before the text, per value like colors(): ['open' => 'lock-open'], a closure getting the value and
     * the row, or an enum's own icon() method.
     */
    public function icons(null|array|Closure $icons): static
    {
        $this->icons = $icons;

        return $this;
    }

    public function getIcon(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->icons, 'icon', $value, $row);
    }

    /**
     * xs, sm, md (the default), lg, xl, 2xl or 3xl.
     */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    /**
     * The full color with light text, instead of the soft background.
     */
    public function solid(bool $solid = true): static
    {
        $this->solid = $solid;

        return $this;
    }

    public function isSolid(): bool
    {
        return $this->solid;
    }

    public function rounded(bool $rounded = true): static
    {
        $this->rounded = $rounded;

        return $this;
    }

    public function isRounded(): bool
    {
        return $this->rounded;
    }

    /**
     * Only a dot in the value's color, the text as its tooltip and accessible name; $pulse adds a ring around it.
     */
    public function dot(bool $dot = true, bool $pulse = false): static
    {
        $this->dot = $dot;
        $this->pulse = $dot && $pulse;

        return $this;
    }

    public function isDot(): bool
    {
        return $this->dot;
    }

    public function isPulse(): bool
    {
        return $this->pulse;
    }
}
