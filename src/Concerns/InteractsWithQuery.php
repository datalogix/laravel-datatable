<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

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

        foreach ($this->columns() as $column) {
            $column->usingModel($this->baseQuery->getModel());
        }

        return $this;
    }

    public function query(): Builder
    {
        $query = clone $this->baseQuery;

        if ($this->queryModifier) {
            ($this->queryModifier)($query);
        }

        return $query;
    }

    public function apply(DataTableState $state): Builder
    {
        $query = $this->withColumnRelations($this->query());

        $this->applySearch($query, $state);
        $this->applyFilters($query, $state);
        $this->applySort($query, $state);

        return $query;
    }

    /**
     * Loads the relations the columns read ("author" for "author.name", "tags" for a RelationColumn on
     * tags) along with the rows, instead of one query per row and column.
     */
    public function withColumnRelations(Builder $query): Builder
    {
        $relations = [];

        foreach ($this->columns() as $column) {
            if (($relation = RelationPath::relationPrefix($query->getModel(), $column->name())) !== null) {
                $relations[$relation] = $relation;
            }
        }

        return $relations === [] ? $query : $query->with(array_values($relations));
    }
}
