<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

trait InteractsWithSearch
{
    protected ?array $searchColumns = null;

    protected bool $scoutSearch = false;

    protected ?Closure $scoutSearchCallback = null;

    protected bool $scoutRelevanceSort = true;

    /**
     * Scout's hits for each search this builder made, by search.
     *
     * @var array<string, array<int, int|string>>
     */
    protected array $scoutKeys = [];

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
        $this->scoutKeys = [];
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

        foreach ($this->getColumns() as $column) {
            if ($column->isSearchable()) {
                $columns[$column->getSearchColumn()] = $column->getSearchMode();
            }
        }

        return $columns;
    }

    /**
     * @return array<int, int|string>|null The keys Scout found, best match first, for a relevance sort; null otherwise.
     */
    protected function applySearch(Builder $query, DataTableState $state): ?array
    {
        if ($state->search === '') {
            return null;
        }

        if ($this->scoutSearch) {
            return $this->applyScoutSearch($query, $state);
        }

        $columns = $this->resolvedSearchColumns();

        if ($columns === []) {
            return null;
        }

        $query->where(function (Builder $nestedQuery) use ($columns, $state): void {
            foreach ($columns as $column => $mode) {
                // "author.name" searches the author's name: a row matches when its author does.
                $relationPath = RelationPath::resolve($nestedQuery->getModel(), $column);

                if ($relationPath instanceof RelationPath) {
                    $nestedQuery->orWhereHas($relationPath->relation, fn (Builder $q) => $this->whereSearchMatches($q, $relationPath->column, $mode, $state->search));
                } else {
                    $nestedQuery->orWhere(fn (Builder $q) => $this->whereSearchMatches($q, $column, $mode, $state->search));
                }
            }
        });

        return null;
    }

    protected function whereSearchMatches(Builder $query, string $column, LikeMode|FullTextMode|null $mode, string $search): void
    {
        match (true) {
            $mode === null => ExactMatch::apply($query, $column, $search),
            $mode instanceof FullTextMode => $query->whereFullText($column, $search, $mode->options()),
            default => $mode->apply($query, $column, $search),
        };
    }

    protected function applyScoutSearch(Builder $query, DataTableState $state): ?array
    {
        $model = $query->getModel();

        // Asked once per search: the rows, their count and the summaries of one render each apply() the search,
        // and each would otherwise call the search engine again.
        $keys = $this->scoutKeys[$state->search] ??= $this->searchScoutKeys($model, $state->search);

        // Qualified: the table's query may join another table that has an "id" column too.
        $query->whereIn($model->getQualifiedKeyName(), $keys);

        return $this->scoutRelevanceSort ? $keys : null;
    }

    /**
     * @return array<int, int|string>
     */
    protected function searchScoutKeys(Model $model, string $search): array
    {
        if (! method_exists($model, 'search')) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must use the [Laravel\Scout\Searchable] trait to use Scout search.',
                $model::class,
            ));
        }

        $scoutBuilder = $model->search($search);

        if ($this->scoutSearchCallback) {
            ($this->scoutSearchCallback)($scoutBuilder);
        }

        // Scout engines return one page of hits unless told otherwise (20 on Algolia and Meilisearch),
        // which would silently cap every search at that; an explicit take() in the callback wins.
        $limit = config('datatable.scout_limit', 1000);

        if ($scoutBuilder->limit === null && $limit !== null) {
            $scoutBuilder->take((int) $limit);
        }

        return $scoutBuilder->keys()->values()->all();
    }

    /**
     * ORDER BY the position of each key in Scout's hits: CASE key WHEN k1 THEN 0 WHEN k2 THEN 1 ... END.
     */
    protected function applyScoutRelevanceSort(Builder $query, array $scoutKeys): void
    {
        $column = $query->getQuery()->getGrammar()->wrap($query->getModel()->getQualifiedKeyName());
        // The positions are ours, written as numbers: as parameters, SQL Server would run out of them (2100,
        // a whereIn of the same keys already takes as many) and Postgres may sort them as text. Integer keys
        // go in as numbers too; any other key is a parameter.
        $integers = array_filter($scoutKeys, is_int(...)) === $scoutKeys;
        $cases = '';
        $bindings = [];

        foreach (array_values($scoutKeys) as $position => $key) {
            $cases .= $integers ? " when {$key} then {$position}" : " when ? then {$position}";

            if (! $integers) {
                $bindings[] = $key;
            }
        }

        $query->orderByRaw("case {$column}{$cases} else ".count($scoutKeys).' end', $bindings);
    }
}
