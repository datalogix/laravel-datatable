<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Rows whose number is between a minimum and a maximum, both included.
 */
class NumberRangeFilter extends RangeFilter
{
    protected function isValidBound(string $bound): bool
    {
        // "1e999" is numeric too, but infinite: no database takes it.
        return is_numeric($bound) && is_finite((float) $bound);
    }

    protected function whereBound(Builder $query, string $column, string $operator, string $bound): void
    {
        // As a number, not text: a JSON value or an expression has no numeric type for the database to compare by.
        $query->where($column, $operator, filter_var($bound, FILTER_VALIDATE_INT) !== false ? (int) $bound : (float) $bound);
    }

    public function getInputType(): string
    {
        return 'number';
    }
}
