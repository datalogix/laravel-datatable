<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

trait InteractsWithSort
{
    protected array $sorts = [];

    protected bool $stableSort = true;

    public function sort(string $column, string $direction = 'asc'): static
    {
        $direction = strtolower($direction);

        // Like an unknown search mode: 'descending' or a typo is an error, not a silent ascending sort.
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("The sort direction [{$direction}] for [{$column}] must be [asc] or [desc].");
        }

        $this->sorts[$column] = $direction;

        return $this;
    }

    /**
     * Whether the primary key is appended as the last ORDER BY (on by default), see applyStableSort().
     */
    public function stableSort(bool $stableSort = true): static
    {
        $this->stableSort = $stableSort;

        return $this;
    }

    public function getSorts(): array
    {
        return $this->sorts;
    }

    /**
     * $sorts without the columns this table can't sort by: a URL, or a session saved before a column stopped
     * being sortable, can name any. What is left may be empty, and then the table sorts by its default.
     *
     * @param  array<string, string>  $sorts
     * @return array<string, string>
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function allowedSorts(array $sorts): array
    {
        // A state built by hand may carry anything as a direction: only asc and desc are sorts.
        return array_filter(
            $sorts,
            fn (mixed $direction, int|string $column): bool => in_array($direction, ['asc', 'desc'], true) && $this->canSortBy((string) $column),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    protected function canSortBy(string $sortColumn): bool
    {
        foreach ($this->getColumns() as $column) {
            if ($column->getSortColumn() === $sortColumn) {
                return true;
            }
        }

        return false;
    }

    protected function applySort(Builder $query, DataTableState $state, ?array $scoutKeys = null): void
    {
        $this->assertDefaultSortsAreSortable();
        $this->assertSortableColumnsCanSort($query);

        $sorts = $this->allowedSorts($state->sorts) ?: $this->getSorts();

        // Searched through Scout with no sort to follow: the most relevant hits first, as the engine ranked them.
        $byRelevance = $sorts === [] && $scoutKeys !== null && $scoutKeys !== [];

        // The table's sort, the user's above all, or Scout's relevance replaces any order the query came with
        // (Post::latest()...).
        if ($sorts !== [] || $byRelevance) {
            $query->reorder();
        }

        if ($byRelevance) {
            $this->applyScoutRelevanceSort($query, $scoutKeys);
        }

        foreach ($sorts as $sortColumn => $sortDirection) {
            $relationPath = RelationPath::resolve($query->getModel(), $sortColumn);

            $query->orderBy(
                $relationPath instanceof RelationPath ? $this->relationSortQuery($query, $relationPath, $sortColumn) : $sortColumn,
                $sortDirection,
            );
        }

        if ($this->stableSort) {
            $this->applyStableSort($query);
        }
    }

    /**
     * Sorting by "author.name" orders by a subquery reading the author's name for each row, one relation
     * level per nested subquery: no join, so the rows and their columns stay the model's own. Only a path
     * of single-record relations has one value per row to sort by.
     */
    protected function relationSortQuery(Builder $query, RelationPath $path, string $sortColumn): Builder
    {
        if (! $path->isSingle()) {
            throw new LogicException("The data table can't sort by [{$sortColumn}]: [{$path->relation}] doesn't hold a single record per row.");
        }

        $subquery = null;

        for ($level = count($path->relations) - 1; $level >= 0; $level--) {
            $relation = $path->relations[$level];
            $parentQuery = $level === 0 ? $query : $path->relations[$level - 1]->getRelated()->newQuery();

            // With the relation's own constraints, the way whereHas() adds them: a hasOne(...)->where('primary', true)
            // sorts by the primary record, not by any of them.
            $subquery = $relation->getRelationExistenceQuery(
                $relation->getRelated()->newQueryWithoutRelationships(),
                $parentQuery,
                $subquery === null ? [$path->column] : ['datatable_sort' => $subquery],
            )->mergeConstraintsFrom($relation->getQuery())->limit(1);
        }

        return $subquery;
    }

    /**
     * Rows that tie on every sort (or a table with no sort at all) come back in whatever order the database
     * picks, which can change between two page requests: a row then shows up on two pages, or on none.
     * Grouped, distinct and union queries are left alone, since the key may not be valid in their ORDER BY.
     */
    protected function applyStableSort(Builder $query): void
    {
        $base = $query->getQuery();

        if ($base->groups || $base->distinct || $base->unions) {
            return;
        }

        $model = $query->getModel();
        $keys = [$model->getKeyName(), $model->getQualifiedKeyName()];

        foreach ($base->orders ?? [] as $order) {
            if (in_array($order['column'] ?? null, $keys, true)) {
                return;
            }
        }

        $query->orderBy($model->getQualifiedKeyName());
    }

    /**
     * A column sortable through a to-many relation has no single value per row to sort by: refused as the table is
     * built, rather than offering a header that throws once clicked.
     */
    protected function assertSortableColumnsCanSort(Builder $query): void
    {
        foreach ($this->getColumns() as $column) {
            $relationPath = $column->getSortColumn() === null ? null : RelationPath::resolve($query->getModel(), $column->getSortColumn());

            if ($relationPath instanceof RelationPath && ! $relationPath->isSingle()) {
                throw new LogicException("The data table can't sort by [{$column->getSortColumn()}]: [{$relationPath->relation}] doesn't hold a single record per row. Remove ->sortable() from the [{$column->getName()}] column.");
            }
        }
    }

    protected function assertDefaultSortsAreSortable(): void
    {
        foreach ($this->getSorts() as $sortColumn => $direction) {
            if (! $this->canSortBy($sortColumn)) {
                throw new LogicException(
                    "The default sort column [{$sortColumn}] is not registered as sortable on any column. Mark it with ->sortable() on the matching Column, or remove it from ->sort()."
                );
            }
        }
    }
}
