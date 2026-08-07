<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Support\Carbon;
use Throwable;

class DateColumn extends Column
{
    protected ?string $format = null;

    public function format(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    protected function render(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        if (! $value instanceof Carbon) {
            try {
                $value = Carbon::parse($value);
            } catch (Throwable) {
                return e($value);
            }
        }

        return $value->format($this->format ?? ($value->isStartOfDay() ? 'd/m/Y' : 'd/m/Y H:i:s'));
    }
}
