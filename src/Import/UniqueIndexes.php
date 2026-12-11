<?php

namespace Datalogix\DataTable\Import;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * The unique indexes of a model's table that a fast upsert can rely on: a partial one ("where deleted_at is null")
 * is left out, since ON CONFLICT can't use it, and one on an expression (lower(email)) only counts as present,
 * since getIndexes() leaves its expression out of the columns.
 *
 * @phpstan-consistent-constructor
 */
class UniqueIndexes
{
    /**
     * @param  array<int, array<int, string>>  $columns
     */
    public function __construct(protected array $columns, protected bool $hasExpressionIndex) {}

    public static function for(Model $model): static
    {
        $indexes = collect($model->getConnection()->getSchemaBuilder()->getIndexes($model->getTable()))
            ->filter(fn (array $index): bool => ($index['unique'] || $index['primary']) && ! static::isPartialIndex($model, $index['name']));

        [$expressions, $indexes] = $indexes->partition(fn (array $index): bool => $index['columns'] === [] || static::isExpressionIndex($model, $index['name']));

        return new static($indexes->map(fn (array $index): array => $index['columns'])->values()->all(), $expressions->isNotEmpty());
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    public function hasExpressionIndex(): bool
    {
        return $this->hasExpressionIndex;
    }

    protected static function isExpressionIndex(Model $model, string $index): bool
    {
        $connection = $model->getConnection();
        $table = $connection->getTablePrefix().Str::afterLast($model->getTable(), '.');

        try {
            return (bool) match ($connection->getDriverName()) {
                'pgsql' => $connection->scalar('select i.indexprs is not null from pg_index i join pg_class ic on ic.oid = i.indexrelid join pg_class tc on tc.oid = i.indrelid where lower(ic.relname) = lower(?) and tc.relname = ?', [$index, $table]),
                'sqlite' => $connection->scalar('select count(*) from pragma_index_xinfo(?) where cid = -2', [$index]),
                'mysql' => $connection->scalar('select count(*) from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ? and expression is not null', [$table, $index]),
                default => false,
            };
        } catch (Throwable) {
            // MariaDB has no functional indexes (nor that column).
            return false;
        }
    }

    protected static function isPartialIndex(Model $model, string $index): bool
    {
        $connection = $model->getConnection();
        $table = $connection->getTablePrefix().Str::afterLast($model->getTable(), '.');

        return (bool) match ($connection->getDriverName()) {
            'pgsql' => $connection->scalar('select i.indpred is not null from pg_index i join pg_class ic on ic.oid = i.indexrelid join pg_class tc on tc.oid = i.indrelid where lower(ic.relname) = lower(?) and tc.relname = ?', [$index, $table]),
            'sqlite' => $connection->scalar('select "partial" from pragma_index_list(?) where lower(name) = lower(?)', [$table, $index]),
            default => false,
        };
    }
}
