<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\LikeMode;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

trait InteractsWithSearch
{
    protected ?array $searchColumns = null;

    protected bool $scoutSearch = false;

    protected ?Closure $scoutSearchCallback = null;

    public function searchUsing(array $columns): static
    {
        $this->searchColumns = [];

        foreach ($columns as $key => $value) {
            if (is_int($key)) {
                $this->searchColumns[$value] = LikeMode::Any;

                continue;
            }

            $this->searchColumns[$key] = is_string($value) ? (LikeMode::tryFrom($value) ?? FullTextMode::tryFrom($value)) : $value;
        }

        return $this;
    }

    public function searchUsingScout(?Closure $callback = null): static
    {
        $this->scoutSearch = true;
        $this->scoutSearchCallback = $callback;

        return $this;
    }

    public function hasSearch(): bool
    {
        return $this->scoutSearch || $this->resolvedSearchColumns() !== [];
    }

    protected function resolvedSearchColumns(): array
    {
        if ($this->searchColumns !== null) {
            return $this->searchColumns;
        }

        $columns = [];

        foreach ($this->columns() as $column) {
            if ($column->isSearchable()) {
                $columns[$column->searchColumn()] = $column->searchMode();
            }
        }

        return $columns;
    }

    protected function applySearch(Builder $query, DataTableState $state): void
    {
        if ($state->search === '') {
            return;
        }

        if ($this->scoutSearch) {
            $this->applyScoutSearch($query, $state);

            return;
        }

        $columns = $this->resolvedSearchColumns();

        if ($columns === []) {
            return;
        }

        $query->where(function (Builder $nestedQuery) use ($columns, $state): void {
            foreach ($columns as $column => $mode) {
                if ($mode === null) {
                    $nestedQuery->orWhere($column, $state->search);

                    continue;
                }

                if ($mode instanceof FullTextMode) {
                    $nestedQuery->orWhereFullText($column, $state->search, $mode->options());

                    continue;
                }

                if (LikeMode::whereLikeMacroAvailable()) {
                    [$start, $end] = $mode->wildcards();

                    $nestedQuery->orWhere(fn (Builder $q) => $q->whereLike($column, LikeMode::escape($state->search), $start, $end));

                    continue;
                }

                $nestedQuery->orWhere($column, 'like', $mode->pattern($state->search));
            }
        });
    }

    protected function applyScoutSearch(Builder $query, DataTableState $state): void
    {
        $model = $query->getModel();

        if (! method_exists($model, 'search')) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must use the [Laravel\Scout\Searchable] trait to use Scout search.',
                $model::class,
            ));
        }

        $scoutBuilder = $model::search($state->search);

        if ($this->scoutSearchCallback) {
            ($this->scoutSearchCallback)($scoutBuilder);
        }

        $query->whereIn($model->getKeyName(), $scoutBuilder->keys());
    }
}
