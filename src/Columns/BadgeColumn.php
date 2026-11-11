<?php

namespace Datalogix\DataTable\Columns;

use Closure;

class BadgeColumn extends Column
{
    protected null|array|Closure $colors = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function colors(null|array|Closure $colors): static
    {
        $this->colors = $colors;

        return $this;
    }

    public function color(mixed $value, mixed $row): ?string
    {
        return $this->resolveForValue($this->colors, 'color', $value, $row);
    }
}
