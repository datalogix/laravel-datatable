<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use LogicException;

trait InteractsWithSummaries
{
    public function hasSummaries(): bool
    {
        foreach ($this->columns() as $column) {
            if ($column->getSummaries() !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each summarized column's aggregates over every row the table lists in $state (search and filters, every
     * page), in a single query: ['total' => ['sum' => 1234.5, 'avg' => 61.7]]. A count is of the rows that
     * have a value in the column.
     *
     * @return array<string, array<string, mixed>>
     */
    public function summaries(DataTableState $state): array
    {
        $query = $this->apply($state);
        $model = $query->getModel();
        // Over the table's own query as a subquery: its select, grouping or withCount() stay its own business.
        $base = $query->toBase()->reorder();
        $grammar = $base->getGrammar();
        $selects = [];
        $aliases = [];

        foreach ($this->columns() as $column) {
            foreach ($column->getSummaries() as $function) {
                if (RelationPath::relationPrefix($model, $column->name()) !== null) {
                    throw new LogicException("The data table can't summarize [{$column->name()}]: it is read through a relation, not a column of the table's own.");
                }

                $alias = 'datatable_summary_'.count($aliases);
                $aliases[$alias] = [$column->name(), $function];
                $summarized = $grammar->wrap('datatable_summarized.'.$this->summarizedColumn($query, $column->name()));
                $selects[] = "{$function}(".$column->summaryExpression($summarized, $grammar).') as '.$grammar->wrap($alias);
            }
        }

        if ($selects === []) {
            return [];
        }

        $row = (array) ($base->newQuery()->fromSub($base, 'datatable_summarized')->selectRaw(implode(', ', $selects))->first() ?? []);
        $summaries = [];

        foreach ($aliases as $alias => [$name, $function]) {
            $summaries[$name][$function] = $row[$alias] ?? null;
        }

        return $summaries;
    }

    /**
     * The name of $name as a column of the table's query, which the aggregates read as a subquery: "posts.id"
     * there is "id". A dotted name of anything else (a JSON "meta.price") is no column of it.
     */
    protected function summarizedColumn(Builder $query, string $name): string
    {
        if (! str_contains($name, '.')) {
            return $name;
        }

        [$table, $column] = explode('.', $name, 2);
        $tables = [$query->getModel()->getTable()];

        foreach ($query->getQuery()->joins ?? [] as $join) {
            if (is_string($join->table)) {
                $tables[] = Str::afterLast(preg_replace('/\s+as\s+/i', ' as ', $join->table), ' as ');
            }
        }

        if (! in_array($table, $tables, true) || str_contains($column, '.')) {
            throw new LogicException("The data table can't summarize [{$name}]: it isn't a column of the table's query.");
        }

        return $column;
    }
}
