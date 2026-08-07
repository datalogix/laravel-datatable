<?php

namespace Datalogix\DataTable\Columns;

use BackedEnum;
use Closure;

use function Illuminate\Support\enum_value;

class BadgeColumn extends Column
{
    protected null|array|Closure $colors = null;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function colors(null|array|Closure $colors): static
    {
        $this->colors = $colors;

        return $this;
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
