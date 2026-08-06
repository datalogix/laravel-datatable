<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Illuminate\Database\Eloquent\Builder;

trait InteractsWithSort
{
    protected array $sorts = [];

    public function sort(string $column, string $direction = 'asc'): static
    {
        $this->sorts[$column] = $direction === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    public function sorts(): array
    {
        return $this->sorts;
    }

    protected function canSortBy(string $sortColumn): bool
    {
        foreach ($this->columns() as $column) {
            if ($column->sortColumn() === $sortColumn) {
                return true;
            }
        }

        return false;
    }

    protected function applySort(Builder $query, DataTableState $state): void
    {
        $sorts = $state->sorts;

        if ($sorts === []) {
            $sorts = $this->sorts();
        }

        foreach ($sorts as $sortColumn => $sortDirection) {
            if (! $this->canSortBy($sortColumn)) {
                continue;
            }

            $query->orderBy($sortColumn, $sortDirection === 'desc' ? 'desc' : 'asc');
        }
    }
}
