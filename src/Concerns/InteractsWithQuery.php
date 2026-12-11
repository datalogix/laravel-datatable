<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

trait InteractsWithQuery
{
    protected Builder $baseQuery;

    protected ?Closure $queryModifier = null;

    public function modifyQueryUsing(Closure $callback): static
    {
        $this->queryModifier = $callback;

        return $this;
    }

    public function for(string|Builder $source): static
    {
        if (is_string($source)) {
            if (! is_subclass_of($source, Model::class)) {
                throw new InvalidArgumentException("[{$source}] must be an Eloquent model.");
            }

            $model = new $source;
            $this->baseQuery = $model->newQuery();
        } else {
            $this->baseQuery = clone $source;
        }

        $model = $this->baseQuery->getModel();

        foreach ($this->getColumns() as $column) {
            $column->usingModel($model);
        }

        return $this;
    }

    protected function baseModel(): ?Model
    {
        return isset($this->baseQuery) ? $this->baseQuery->getModel() : null;
    }

    public function getQuery(): Builder
    {
        if (! isset($this->baseQuery)) {
            throw new LogicException("The data table [{$this->name}] has no query: call ->for(Post::class) or ->for(Post::query()) on it.");
        }

        $query = clone $this->baseQuery;

        if ($this->queryModifier) {
            ($this->queryModifier)($query);
        }

        return $this->groupOrWheres($query);
    }

    /**
     * Every where the table adds (search, filters, a record's key, a selection) is ANDed onto the query's own:
     * Post::where(...)->orWhere(...) would otherwise read "a or b and posts.id = ?", and let rows outside of it
     * through. Its wheres go in one group first, the way Eloquent groups a scope's.
     */
    protected function groupOrWheres(Builder $query): Builder
    {
        $base = $query->getQuery();

        $hasOr = array_filter($base->wheres, fn (array $where): bool => str_starts_with(strtolower($where['boolean'] ?? 'and'), 'or')) !== [];

        if (! $hasOr) {
            return $query;
        }

        $group = $base->forNestedWhere();
        $group->wheres = $base->wheres;
        $group->bindings['where'] = $base->bindings['where'];

        $base->wheres = [];
        $base->bindings['where'] = [];
        $base->addNestedWhereQuery($group);

        return $query;
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function apply(DataTableState $state): Builder
    {
        $query = $this->withColumnRelations($this->getQuery());

        $scoutKeys = $this->applySearch($query, $state);
        $this->applyFilters($query, $state);
        $this->applySort($query, $state, $scoutKeys);

        return $query;
    }

    /**
     * Loads the relations the columns read ("author" for "author.name", "tags" for a RelationColumn on
     * tags) along with the rows, instead of one query per row and column.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function withColumnRelations(Builder $query): Builder
    {
        $relations = [];

        foreach ($this->getColumns() as $column) {
            if (($relation = RelationPath::relationPrefix($query->getModel(), $column->getName())) !== null) {
                $relations[$relation] = $relation;
            }
        }

        if ($relations === []) {
            return $query;
        }

        // A relation the query already loads keeps its own constraint (with(['tags' => fn ...])): with() would replace
        // it, and a nested "author.company" its "author", with an unconstrained one.
        $eagerLoads = $query->getEagerLoads();

        return $query->with(array_values($relations))->setEagerLoads([...$query->getEagerLoads(), ...$eagerLoads]);
    }
}
