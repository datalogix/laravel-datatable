<?php

namespace Datalogix\DataTable\Columns;

class ProgressColumn extends Column
{
    protected float $max = 100.0;

    protected ?string $color = null;

    /**
     * @var array<int|string, string>|null
     */
    protected ?array $thresholds = null;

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

    public function getMax(): float
    {
        return $this->max;
    }

    /**
     * The bar's color, a tallkit color name ('blue', 'green'...) or 'accent'; null keeps it neutral.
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
     * The color the bar takes from a percentage on: [80 => 'amber', 100 => 'red'] turns it amber at 80% and red
     * when full. Below the first limit it keeps color().
     *
     * @param  array<int|string, string>|null  $thresholds
     */
    public function thresholds(?array $thresholds): static
    {
        $this->thresholds = $thresholds;

        return $this;
    }

    /**
     * @return array<int|string, string>|null
     */
    public function getThresholds(): ?array
    {
        return $this->thresholds;
    }

    public function getPercent(mixed $value): float
    {
        if (blank($value)) {
            return 0.0;
        }

        return max(0.0, min(100.0, ((float) $this->plainExportValue($value) / $this->max) * 100));
    }
}
