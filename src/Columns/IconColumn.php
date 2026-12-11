<?php

namespace Datalogix\DataTable\Columns;

use Closure;

class IconColumn extends Column
{
    protected null|array|Closure $icons = null;

    protected null|array|Closure $classes = null;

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
     * The CSS classes of the icon for each value (e.g. `text-green-500`), literal Tailwind classes: `<tk:icon>` has
     * no color of its own, unlike `<tk:badge>`, which BadgeColumn::colors() gives a color name.
     */
    public function classes(null|array|Closure $classes): static
    {
        $this->classes = $classes;

        return $this;
    }

    public function getIcon(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->icons, 'icon', $value, $row);
    }

    /**
     * Falls back to an enum's own iconClass() method (not color(), which a BadgeColumn reads as a color name).
     */
    public function getIconClass(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->classes, 'iconClass', $value, $row);
    }
}
