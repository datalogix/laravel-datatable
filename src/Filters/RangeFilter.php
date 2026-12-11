<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Two inputs, "from" and "to": rows whose value is within them, either end left open when empty.
 */
abstract class RangeFilter extends Filter
{
    protected function defaultView(): ?string
    {
        return 'datatable::filters.range';
    }

    /**
     * Only ['from' => ..., 'to' => ...], each a valid bound or empty: anything else the client sends is dropped.
     *
     * @return array{from?: string, to?: string}|null
     */
    protected function acceptedValue(mixed $value): mixed
    {
        if ($this->query instanceof \Closure) {
            return $value;
        }

        if (! is_array($value)) {
            return null;
        }

        $range = [];

        foreach (['from', 'to'] as $end) {
            $bound = $value[$end] ?? null;

            if (is_scalar($bound) && ($bound = trim((string) $bound)) !== '' && $this->isValidBound($bound)) {
                $range[$end] = $bound;
            }
        }

        return $range === [] ? null : $range;
    }

    abstract protected function isValidBound(string $bound): bool;

    abstract protected function whereBound(Builder $query, string $column, string $operator, string $bound): void;

    protected function whereMatches(Builder $query, string $column, string|int|float|bool|array $value): void
    {
        if (isset($value['from'])) {
            $this->whereBound($query, $column, '>=', $value['from']);
        }

        if (isset($value['to'])) {
            $this->whereBound($query, $column, '<=', $value['to']);
        }
    }

    /**
     * The input type of both ends: "date", "number"...
     */
    abstract public function getInputType(): string;
}
