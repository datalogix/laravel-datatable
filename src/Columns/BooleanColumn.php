<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\Filter;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

class BooleanColumn extends Column
{
    /**
     * @var array{true: string, false: string, null: ?string}
     */
    protected array $icons = ['true' => 'check', 'false' => 'close', 'null' => 'minus'];

    /**
     * @var array{true: string, false: string, null: string}
     */
    protected array $classes = ['true' => 'text-green-500', 'false' => 'text-red-500', 'null' => 'text-zinc-400'];

    /**
     * The icon of each value; a null $null shows nothing for no value. ->icons(true: 'thumb-up', false: 'thumb-down').
     */
    public function icons(string $true = 'check', string $false = 'close', ?string $null = 'minus'): static
    {
        $this->icons = ['true' => $true, 'false' => $false, 'null' => $null];

        return $this;
    }

    /**
     * The icon's classes for each value (its color above all): literal Tailwind classes, for the build to find.
     */
    public function classes(
        string $true = 'text-green-500',
        string $false = 'text-red-500',
        string $null = 'text-zinc-400',
    ): static {
        $this->classes = ['true' => $true, 'false' => $false, 'null' => $null];

        return $this;
    }

    public function getIcon(?bool $value): ?string
    {
        return $this->icons[$this->key($value)];
    }

    public function getIconClass(?bool $value): string
    {
        return $this->classes[$this->key($value)];
    }

    private function key(?bool $value): string
    {
        return match ($value) {
            true => 'true',
            false => 'false',
            null => 'null',
        };
    }

    protected function defaultFilter(string $name): ?Filter
    {
        return BooleanFilter::make(name: $name);
    }

    protected function defaultView(): ?string
    {
        return $this->resolveView();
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
