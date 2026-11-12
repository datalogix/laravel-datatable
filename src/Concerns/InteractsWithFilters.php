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
        $this->assertFilterNameIsFree($filter->name());

        $this->filters[] = $filter;

        return $this;
    }

    /**
     * The name keys the filter's value in the state: two filters by one name, the table's or a column's, would
     * share it and both apply.
     */
    protected function assertFilterNameIsFree(string $name): void
    {
        foreach ($this->allFilters() as $existing) {
            if ($existing->name() === $name) {
                throw new LogicException("The data table already has a filter named [{$name}]. Give each filter its own name.");
            }
        }
    }

    public function filters(): array
    {
        return $this->filters;
    }

    /**
     * The table's own filters, then those of its filterable columns.
     *
     * @return list<Filter>
     */
    public function allFilters(): array
    {
        return [...$this->filters(), ...array_values(array_map(
            static fn (Column $column): Filter => $column->filter(),
            $this->resolvedFilterableColumns(),
        ))];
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
