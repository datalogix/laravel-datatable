<?php

namespace Datalogix\DataTable\Columns;

class RatingColumn extends Column
{
    protected int $max = 5;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function max(int $max): static
    {
        // range(1, 0) is [1, 0]: two stars for a max of 0.
        $this->max = max(1, $max);

        return $this;
    }

    public function getMax(): int
    {
        return $this->max;
    }

    /**
     * @return bool[] One entry per star, up to max(): true where the star is filled.
     */
    public function stars(mixed $value): array
    {
        $filled = (int) round(max(0, min($this->max, (float) $this->plainExportValue($value))));

        return array_map(fn (int $star) => $star <= $filled, range(1, $this->max));
    }
}
