<?php

namespace Datalogix\DataTable\Columns;

use BackedEnum;
use Closure;

use function Illuminate\Support\enum_value;

class IconColumn extends Column
{
    protected null|array|Closure $icons = null;

    protected null|array|Closure $colors = null;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function icons(null|array|Closure $icons): static
    {
        $this->icons = $icons;

        return $this;
    }

    /**
     * Unlike BadgeColumn::colors(), which feeds tallkit's `<tk:badge>` a semantic color token,
     * this sets a literal CSS class on the icon (e.g. `text-green-500`), since `<tk:icon>` has
     * no color prop of its own.
     */
    public function colors(null|array|Closure $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    public function icon(mixed $value, mixed $row): ?string
    {
        if ($this->icons instanceof Closure) {
            return ($this->icons)($value, $row);
        }

        $key = enum_value($value);

        if (is_array($this->icons) && is_scalar($key) && array_key_exists($key, $this->icons)) {
            return $this->icons[$key];
        }

        if ($value instanceof BackedEnum && method_exists($value, 'icon')) {
            return $value->icon();
        }

        return null;
    }

    public function color(mixed $value, mixed $row): ?string
    {
        if ($this->colors instanceof Closure) {
            return ($this->colors)($value, $row);
        }

        $key = enum_value($value);

        if (is_array($this->colors) && is_scalar($key) && array_key_exists($key, $this->colors)) {
            return $this->colors[$key];
        }

        if ($value instanceof BackedEnum && method_exists($value, 'color')) {
            return $value->color();
        }

        return null;
    }
}
