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

    protected bool $collapsibleFilters = false;

    /**
     * Adds filters, in order: ->filter(SelectFilter::make('status'), BooleanFilter::make('active')).
     */
    public function filter(Filter ...$filters): static
    {
        foreach ($filters as $filter) {
            $this->addFilter($filter);
        }

        return $this;
    }

    protected function addFilter(Filter $filter): void
    {
        $this->assertFilterNameIsFree($filter->getName());

        $this->filters[] = $filter;
    }

    /**
     * The name keys the filter's value in the state: two filters by one name, the table's or a column's, would
     * share it and both apply.
     */
    protected function assertFilterNameIsFree(string $name): void
    {
        foreach ($this->getAllFilters() as $existing) {
            if ($existing->getName() === $name) {
                throw new LogicException("The data table already has a filter named [{$name}]. Give each filter its own name.");
            }
        }
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    /**
     * The table's own filters, then those of its filterable columns.
     *
     * @return list<Filter>
     */
    public function getAllFilters(): array
    {
        return [...$this->getFilters(), ...array_values(array_map(
            static fn (Column $column): Filter => $column->getFilter(),
            $this->resolvedFilterableColumns(),
        ))];
    }

    public function hasFilters(): bool
    {
        return $this->getFilters() !== [];
    }

    /**
     * Puts the table's own filters in a panel that a "Filters" button opens, instead of next to the search. The filters
     * of columns stay under their headers.
     */
    public function collapsibleFilters(bool $collapsible = true): static
    {
        $this->collapsibleFilters = $collapsible;

        return $this;
    }

    public function hasCollapsibleFilters(): bool
    {
        return $this->collapsibleFilters && $this->hasFilters();
    }

    /**
     * How many of the table's own filters narrow it in $state: what the "Filters" button counts.
     */
    public function countActiveFilters(DataTableState $state): int
    {
        return count(array_filter($this->getFilters(), static fn (Filter $filter): bool => $filter->isActive($state)));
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
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function columnFilterModels(): array
    {
        $models = [];

        foreach ($this->resolvedFilterableColumns() as $column) {
            $filter = $column->getFilter();

            if ($filter !== null) {
                $models[$column->getName()] = $filter->getWireModel($this->name);
            }
        }

        return $models;
    }

    protected function resolvedFilterableColumns(): array
    {
        return array_filter(
            $this->getColumns(),
            static fn (Column $column) => $column->isFilterable(),
        );
    }

    protected function applyFilters(Builder $query, DataTableState $state): void
    {
        foreach ($this->getFilters() as $filter) {
            $filter->apply($query, $state);
        }

        foreach ($this->resolvedFilterableColumns() as $column) {
            $column->getFilter()?->apply($query, $state);
        }
    }
}
