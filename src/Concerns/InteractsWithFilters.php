<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

trait InteractsWithFilters
{
    protected array $filters = [];

    public function filter(Filter $filter): static
    {
        $this->filters[] = $filter;

        return $this;
    }

    public function filters(): array
    {
        return $this->filters;
    }

    public function hasFilters(): bool
    {
        return $this->filters() !== [];
    }

    public function hasFilterableColumns(): bool
    {
        return $this->resolvedFilterableColumns() !== [];
    }

    protected function resolvedFilterableColumns(): array
    {
        return array_filter(
            $this->columns(),
            static fn (Column $column) => $column->isFilterable(),
        );
    }

    protected function applyFilters(Builder $query, DataTableState $state): void
    {
        foreach ($this->filters() as $filter) {
            $filter->apply($query, $state);
        }

        foreach ($this->resolvedFilterableColumns() as $column) {
            $column->filter()?->apply($query, $state);
        }
    }
}
