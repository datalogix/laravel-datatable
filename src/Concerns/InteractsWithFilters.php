<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait InteractsWithFilters
{
    protected array $filters = [];

    public function filter(Filter $filter): static
    {
        // The name keys the filter's value in the state: two filters by one name would share it.
        foreach ($this->filters as $existing) {
            if ($existing->name() === $filter->name()) {
                throw new LogicException("The data table already has a filter named [{$filter->name()}]. Give each filter its own name.");
            }
        }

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

    /**
     * Whether any filter sits under a column that is shown to begin with: the filter row has nothing to show otherwise.
     */
    public function hasVisibleFilters(): bool
    {
        foreach ($this->resolvedFilterableColumns() as $column) {
            if (! $column->isHidden()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The Livewire state path of each filterable column's filter, keyed by column name.
     *
     * @return array<string, string>
     */
    public function columnFilterModels(): array
    {
        $models = [];

        foreach ($this->resolvedFilterableColumns() as $column) {
            $filter = $column->filter();

            if ($filter !== null) {
                $models[$column->name()] = $filter->model($this->name);
            }
        }

        return $models;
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
