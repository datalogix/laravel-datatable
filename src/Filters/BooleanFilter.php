<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Yes, no, or either (nothing picked): for a boolean column.
 */
class BooleanFilter extends SelectFilter
{
    protected function configure(): static
    {
        return $this->labels('Yes', 'No');
    }

    /**
     * The words for true and false, translated when shown.
     */
    public function labels(string $true, string $false): static
    {
        return $this->options(['1' => $true, '0' => $false]);
    }

    public function multiple(bool $multiple = true): static
    {
        return $multiple ? throw new LogicException('A BooleanFilter picks one value: yes, no or either.') : $this;
    }

    public function getOptions(): array
    {
        return array_map(static fn (string $label): string => __($label), parent::getOptions());
    }

    protected function acceptedValue(mixed $value): mixed
    {
        return is_array($value) ? null : parent::acceptedValue(is_bool($value) ? (int) $value : $value);
    }

    protected function whereMatches(Builder $query, string $column, string|int|float|bool|array $value): void
    {
        $query->where($column, (bool) (int) $value);
    }
}
