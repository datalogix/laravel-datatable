<?php

namespace Datalogix\DataTable\Columns;

use Closure;

class IconColumn extends Column
{
    protected null|array|Closure $icons = null;

    protected null|array|Closure $colors = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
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
        return $this->resolveForValue($this->icons, 'icon', $value, $row);
    }

    public function color(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->colors, 'color', $value, $row);
    }
}
