<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

trait InteractsWithSearch
{
    protected ?array $searchColumns = null;

    protected bool $scoutSearch = false;

    protected ?Closure $scoutSearchCallback = null;

    protected bool $scoutRelevanceSort = true;

    /**
     * The keys Scout found for the query being built, best match first; null when Scout isn't searching.
     *
     * @var array<int, int|string>|null
     */
    protected ?array $scoutKeys = null;

    public function searchUsing(array $columns): static
    {
        $this->searchColumns = [];

        foreach ($columns as $key => $value) {
            if (is_int($key)) {
                $this->searchColumns[$value] = LikeMode::Any;

                continue;
            }

            // Like Column::searchable(mode:): null or false is an exact match, true a "contains", and a string
            // has to name a mode. Anything else would only fail once someone searches.
            $this->searchColumns[$key] = match (true) {
                $value === null, $value === false => null,
                $value === true => LikeMode::Any,
                $value instanceof LikeMode, $value instanceof FullTextMode => $value,
                is_string($value) => LikeMode::tryFrom($value) ?? FullTextMode::tryFrom($value) ?? throw new InvalidArgumentException(
                    "The search mode [{$value}] for [{$key}] is not a valid LikeMode or FullTextMode value."
                ),
                default => throw new InvalidArgumentException(
                    "The search mode for [{$key}] must be null, a boolean, a mode name or a LikeMode/FullTextMode, ".get_debug_type($value).' given.'
                ),
            };
        }

        return $this;
    }

    /**
     * @param  bool  $orderByRelevance  With no sort (the user's or the table's default), list the hits in the
     *                                  order Scout ranked them, best match first, instead of by primary key.
     */
    public function searchUsingScout(?Closure $callback = null, bool $orderByRelevance = true): static
    {
        $this->scoutSearch = true;
        $this->scoutSearchCallback = $callback;
        $this->scoutRelevanceSort = $orderByRelevance;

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
        $this->scoutKeys = null;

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
                // "author.name" searches the author's name: a row matches when its author does.
                $relationPath = RelationPath::resolve($nestedQuery->getModel(), $column);

                if ($relationPath) {
                    $nestedQuery->orWhereHas($relationPath->relation, fn (Builder $q) => $this->whereSearchMatches($q, $relationPath->column, $mode, $state->search));
                } else {
                    $nestedQuery->orWhere(fn (Builder $q) => $this->whereSearchMatches($q, $column, $mode, $state->search));
                }
            }
        });
    }

    protected function whereSearchMatches(Builder $query, string $column, LikeMode|FullTextMode|null $mode, string $search): void
    {
        match (true) {
            $mode === null => ExactMatch::apply($query, $column, $search),
            $mode instanceof FullTextMode => $query->whereFullText($column, $search, $mode->options()),
            default => $mode->apply($query, $column, $search),
        };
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

        // Scout engines return one page of hits unless told otherwise (20 on Algolia and Meilisearch),
        // which would silently cap every search at that; an explicit take() in the callback wins.
        $limit = config('datatable.scout_limit', 1000);

        if ($scoutBuilder->limit === null && $limit !== null) {
            $scoutBuilder->take((int) $limit);
        }

        $keys = $scoutBuilder->keys()->values()->all();

        // Qualified: the table's query may join another table that has an "id" column too.
        $query->whereIn($model->getQualifiedKeyName(), $keys);

        if ($this->scoutRelevanceSort) {
            $this->scoutKeys = $keys;
        }
    }

    /**
     * ORDER BY the position of each key in Scout's hits: CASE key WHEN k1 THEN 0 WHEN k2 THEN 1 ... END.
     */
    protected function applyScoutRelevanceSort(Builder $query): void
    {
        if ($this->scoutKeys === null || $this->scoutKeys === []) {
            return;
        }

        $column = $query->getQuery()->getGrammar()->wrap($query->getModel()->getQualifiedKeyName());
        // The positions are ours, written as numbers: as parameters, SQL Server would run out of them (2100,
        // a whereIn of the same keys already takes as many) and Postgres may sort them as text. Integer keys
        // go in as numbers too; any other key is a parameter.
        $integers = array_filter($this->scoutKeys, 'is_int') === $this->scoutKeys;
        $cases = '';
        $bindings = [];

        foreach (array_values($this->scoutKeys) as $position => $key) {
            $cases .= $integers ? " when {$key} then {$position}" : " when ? then {$position}";

            if (! $integers) {
                $bindings[] = $key;
            }
        }

        $query->orderByRaw("case {$column}{$cases} else ".count($this->scoutKeys).' end', $bindings);
    }
}
