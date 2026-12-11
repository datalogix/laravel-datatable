<?php

namespace Datalogix\DataTable\Columns;

use Closure;

/**
 * Stars through tallkit's tk:rating, with half stars (4.5 is four and a half). With editable(), the user rates the
 * row by clicking a star.
 */
class RatingColumn extends EditableColumn
{
    /**
     * Read-only unless editable() says otherwise: a rating is mostly shown, not given, in a table.
     */
    protected bool|Closure $editable = false;

    protected int $max = 5;

    protected ?string $color = null;

    protected ?string $size = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function max(int $max): static
    {
        $this->max = max(1, $max);

        return $this;
    }

    public function getMax(): int
    {
        return $this->max;
    }

    /**
     * A color name for the filled stars ('red'...); null is tallkit's yellow.
     */
    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    /**
     * xs, sm (the default), md, lg, xl, 2xl or 3xl.
     */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): string
    {
        return $this->size ?? 'sm';
    }

    /**
     * The value as a rating between 0 and max(), to the nearest half star, read out of the markup formatUsing() gives.
     */
    public function getRating(mixed $value): float
    {
        return max(0, min($this->max, round((float) $this->plainExportValue($value) * 2) / 2));
    }

    /**
     * rules() compare a number of stars (max:3 is three stars), not its length.
     */
    protected function baseRules(): array
    {
        return ['integer'];
    }

    /**
     * A whole number of stars, from 1 to max().
     */
    public function acceptedValue(mixed $value): mixed
    {
        if (! is_numeric($value) || (float) $value !== floor((float) $value)) {
            return null;
        }

        $stars = (int) $value;

        return $stars >= 1 && $stars <= $this->max ? $stars : null;
    }
}
