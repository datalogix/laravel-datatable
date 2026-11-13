<?php

namespace Datalogix\DataTable\Columns;

class ProgressColumn extends Column
{
    protected float $max = 100.0;

    protected ?string $variant = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * The value that fills the bar, like RatingColumn::max(): above zero.
     */
    public function max(float $max): static
    {
        $this->max = $max > 0 ? $max : 1.0;

        return $this;
    }

    public function variant(?string $variant): static
    {
        $this->variant = $variant;

        return $this;
    }

    public function getVariant(): ?string
    {
        return $this->variant;
    }

    public function percent(mixed $value): float
    {
        if (blank($value)) {
            return 0.0;
        }

        return max(0.0, min(100.0, ((float) $this->plainExportValue($value) / $this->max) * 100));
    }
}
