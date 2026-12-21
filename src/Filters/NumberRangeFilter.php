<?php

namespace Datalogix\DataTable\Filters;

use Datalogix\DataTable\Columns\NumberColumn;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rows whose number is between a minimum and a maximum, both included.
 */
class NumberRangeFilter extends RangeFilter
{
    protected ?int $cents = null;

    /**
     * For a column stored in the currency's minor unit (NumberColumn::cents()): the bounds are amounts ("10.50")
     * and filter by the stored value (1050). A number of minor units per unit, a power of 10: cents(1000).
     */
    public function cents(bool|int $cents = true): static
    {
        $this->cents = NumberColumn::resolveCents($cents);

        return $this;
    }

    public function getCents(): ?int
    {
        return $this->cents;
    }

    protected function isValidBound(string $bound): bool
    {
        // "1e999" is numeric too, but infinite: no database takes it.
        return is_numeric($bound) && is_finite((float) $bound);
    }

    protected function whereBound(Builder $query, string $column, string $operator, string $bound): void
    {
        $bound = (string) NumberColumn::toMinorUnits($bound, $this->cents);

        // As a number, not text: a JSON value or an expression has no numeric type for the database to compare by.
        $query->where($column, $operator, filter_var($bound, FILTER_VALIDATE_INT) !== false ? (int) $bound : (float) $bound);
    }

    public function getInputType(): string
    {
        return 'number';
    }
}
