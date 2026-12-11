<?php

namespace Datalogix\DataTable\Columns;

use function Illuminate\Support\enum_value;

class ColorColumn extends Column
{
    protected bool $withText = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function withText(bool $withText = true): static
    {
        $this->withText = $withText;

        return $this;
    }

    public function hasText(): bool
    {
        return $this->withText;
    }

    /**
     * The value lands in a style attribute, where escaping stops it from leaving the attribute but not
     * from adding declarations ("red; background-image: url(...)"). Only a plain color gets through:
     * hex, a named color, or a color function with nothing but numbers, units and separators inside.
     */
    public function getCssColor(mixed $value): ?string
    {
        $value = enum_value($value);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return preg_match('/^(#[0-9a-f]{3,8}|[a-z]+|(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\([0-9a-z.,%\s\/+-]*\))$/i', $value) === 1
            ? $value
            : null;
    }
}
