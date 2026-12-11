<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait InteractsWithSummaries
{
    /**
     * The last summary query's row, and the state it was for: the page's count and the summaries read it alike.
     *
     * @var array{state: DataTableState, row: array<string, mixed>}|null
     */
    protected ?array $summaryRow = null;

    public function hasSummaries(): bool
    {
        foreach ($this->getColumns() as $column) {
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
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function getSummaryValues(DataTableState $state): array
    {
        $row = $this->summaryRow($state);
        $summaries = [];

        foreach ($this->summaryAliases() as $alias => [$column, $function]) {
            $summaries[$column->getName()][$function] = $row[$alias] ?? null;
        }

        return $summaries;
    }

    /**
     * How many rows the table lists in $state, counted by the summaries' own query.
     */
    protected function summaryTotal(DataTableState $state): int
    {
        return (int) ($this->summaryRow($state)['datatable_summary_total'] ?? 0);
    }

    /**
     * @return array<string, array{0: Column, 1: string}> Each aggregate's alias => its column and function.
     */
    protected function summaryAliases(): array
    {
        $aliases = [];

        foreach ($this->getColumns() as $column) {
            foreach ($column->getSummaries() as $function) {
                $aliases['datatable_summary_'.count($aliases)] = [$column, $function];
            }
        }

        return $aliases;
    }

    /**
     * Every aggregate, and the count of rows, in one query over the table's query as a subquery: its select,
     * grouping or withCount() stay its own business. Read once per state.
     *
     * @return array<string, mixed>
     */
    protected function summaryRow(DataTableState $state): array
    {
        if ($this->summaryRow !== null && $this->summaryRow['state'] == $state) {
            return $this->summaryRow['row'];
        }

        $aliases = $this->summaryAliases();

        if ($aliases === []) {
            return [];
        }

        $query = $this->apply($state);
        $model = $query->getModel();
        $base = $query->toBase()->reorder();
        $grammar = $base->getGrammar();
        $selects = ['count(*) as '.$grammar->wrap('datatable_summary_total')];

        foreach ($aliases as $alias => [$column, $function]) {
            if (RelationPath::relationPrefix($model, $column->getName()) !== null) {
                throw new LogicException("The data table can't summarize [{$column->getName()}]: it is read through a relation, not a column of the table's own.");
            }

            $summarized = $grammar->wrap('datatable_summarized.'.$this->summarizedColumn($query, $column->getName()));
            $selects[] = "{$function}(".$column->summaryExpression($summarized, $grammar).') as '.$grammar->wrap($alias);
        }

        $row = (array) ($base->newQuery()->fromSub($base, 'datatable_summarized')->selectRaw(implode(', ', $selects))->first() ?? []);
        $this->summaryRow = ['state' => $state, 'row' => $row];

        return $row;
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

        $selects = array_filter($query->getQuery()->columns ?? [], is_string(...));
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
