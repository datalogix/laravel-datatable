<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\Filter;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

class BooleanColumn extends Column
{
    protected function defaultFilter(string $name): ?Filter
    {
        return BooleanFilter::make(name: $name);
    }

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    /**
     * As 0 or 1, so that a sum counts the true ones and an average gives their share: Postgres and SQL Server
     * have no sum() or avg() of a boolean.
     */
    public function summaryExpression(string $column, Grammar $grammar): string
    {
        return match (true) {
            $grammar instanceof PostgresGrammar => "{$column}::int",
            $grammar instanceof SqlServerGrammar => "cast({$column} as int)",
            default => $column,
        };
    }
}
