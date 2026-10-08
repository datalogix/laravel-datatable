<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Rows whose number is between a minimum and a maximum, both included.
 */
class NumberRangeFilter extends RangeFilter
{
    protected function configure(): static
    {
        return $this->view('datatable::filters.range');
    }

    protected function isValidBound(string $bound): bool
    {
        // "1e999" is numeric too, but infinite: no database takes it.
        return is_numeric($bound) && is_finite((float) $bound);
    }

    protected function whereBound(Builder $query, string $column, string $operator, string $bound): void
    {
        $query->where($column, $operator, $bound + 0);
    }

    public function inputType(): string
    {
        return 'number';
    }
}
