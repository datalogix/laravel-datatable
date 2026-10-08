<?php

namespace Datalogix\DataTable\Columns;

class ProgressColumn extends Column
{
    protected float $max = 100.0;

    protected ?string $variant = null;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function max(float $max): static
    {
        $this->max = $max;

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
        if (blank($value) || $this->max <= 0) {
            return 0.0;
        }

        return max(0.0, min(100.0, ((float) $value / $this->max) * 100));
    }
}
