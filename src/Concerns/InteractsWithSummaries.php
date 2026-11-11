<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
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
            if ($column->getSummaries() !== [] && RelationPath::relationPrefix($model, $column->name()) !== null) {
                throw new LogicException("The data table can't summarize [{$column->name()}]: it is read through a relation, not a column of the table's own.");
            }

            foreach ($column->getSummaries() as $function) {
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
     * there is "id". That subquery has only what the query selects, so a joined table's column must be selected
     * by name ("stats.score", or "stats.score as stats_score", then read through its alias): next to a "*", a bare
     * "score" there could be the table's own column of the same name. A dotted name of anything else (a JSON "meta.price") is no column.
     */
    protected function summarizedColumn(Builder $query, string $name): string
    {
        if (! str_contains($name, '.')) {
            return $name;
        }

        [$table, $column] = explode('.', $name, 2);

        if (str_contains($column, '.')) {
            throw new LogicException("The data table can't summarize [{$name}]: it isn't a column of the table's query.");
        }

        if ($table === $query->getModel()->getTable()) {
            return $column;
        }

        $selects = array_filter($query->getQuery()->columns ?? [], 'is_string');
        $wildcard = $selects === [] || array_filter($selects, fn (string $select): bool => $select === '*' || str_ends_with($select, '.*')) !== [];

        foreach ($selects as $select) {
            $parts = preg_split('/\s+as\s+/i', trim($select));

            if (strtolower(trim($parts[0])) !== strtolower($name)) {
                continue;
            }

            if (isset($parts[1])) {
                return trim($parts[1]);
            }

            // Next to a "*", another table's column of the same name may come first: only an alias tells them apart.
            if (! $wildcard) {
                return $column;
            }
        }

        $alias = str_replace('.', '_', $name);

        throw new LogicException("The data table can't summarize [{$name}]: it isn't a column of the table's query. Another table's column must be selected by name, with an alias of its own: [{$name} as {$alias}].");
    }
}
