<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Support\Number;

class NumberColumn extends Column
{
    protected ?int $decimals = null;

    protected ?string $currency = null;

    protected string $prefix = '';

    protected string $suffix = '';

    public function decimals(int $decimals): static
    {
        $this->decimals = $decimals;

        return $this;
    }

    public function currency(string $currency = 'USD'): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    protected function render(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        $number = $this->currency !== null
            ? Number::currency((float) $value, $this->currency, precision: $this->decimals)
            : Number::format((float) $value, $this->decimals);

        return e($this->prefix.$number.$this->suffix);
    }
}
