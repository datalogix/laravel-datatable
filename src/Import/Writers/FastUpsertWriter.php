<?php

namespace Datalogix\DataTable\Import\Writers;

use Closure;
use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Import\SaveErrors;
use Datalogix\DataTable\Import\UniqueIndexes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * A fast upsert of a whole chunk in a few statements, instead of a lookup and a write per row. Two queries tell
 * which keys the table lists (updates) and which exist outside of it (refused, like a row by row save refuses
 * them); rows matched by the primary key without one are inserted. write() returns the rows left to be saved one
 * by one: those of a batch that can't be written as one (rows with different columns, a key twice in the chunk)
 * and those of a statement that fails, so a bad row still only fails itself.
 *
 * Only a key found as it is in the table is updated. Any other row is inserted, never upserted: a key the
 * database takes for one it has ("SECRET" for "secret" under a case-insensitive collation, maybe another
 * tenant's) then fails the insert on its unique constraint, and the row by row save looks it up the database's way.
 */
class FastUpsertWriter
{
    protected UpsertKeys $keys;

    protected FastAttributes $attributes;

    /**
     * The unique indexes of the table, looked up once per import.
     */
    protected UniqueIndexes $uniqueIndexes;

    /**
     * Whether a failed statement was logged already: once per import is enough to look into.
     */
    protected bool $fallbackLogged = false;

    public function __construct(protected Builder $scope, protected ImportConfiguration $config, protected SaveErrors $saveErrors)
    {
        $model = $scope->getModel();

        $this->keys = new UpsertKeys($model, $config->getUpsertKeys());
        $this->attributes = new FastAttributes($this->keys);
        $this->uniqueIndexes = $this->readUniqueIndexes($model);

        $this->assertUpsertKeysHaveAUniqueConstraint();
    }

    protected function readUniqueIndexes(Model $model): UniqueIndexes
    {
        return UniqueIndexes::for($model);
    }

    /**
     * @param  array<int, array{line: int|string, raw: array, row: array, forced: array}>  $items
     * @param  array{created: int, updated: int}  $counts
     * @param  array<int, ImportRowError>  $errors
     * @return array<int, array{line: int|string, raw: array, row: array, forced: array}>
     */
    public function write(array $items, array &$counts, array &$errors): array
    {
        $model = $this->scope->getModel();
        $primaryKey = $model->getKeyName();
        $byPrimaryKey = $this->keys->includesPrimaryKey();

        $inserts = [];
        $candidates = [];
        $failed = [];

        foreach ($items as $index => $item) {
            $row = $item['row'];

            if ($byPrimaryKey && blank($row[$primaryKey] ?? null)) {
                unset($row[$primaryKey], $item['forced'][$primaryKey]);
                $inserts[] = ['item' => $item, 'row' => $row];

                continue;
            }

            if (! $this->keys->presentIn($row)) {
                return array_values(array_diff_key($items, $failed));
            }

            try {
                $unique = $this->keys->stored($row, $item['forced']);
            } catch (Throwable $exception) {
                $errors[] = $this->saveErrors->make($item['line'], $item['raw'], $exception);
                $failed[$index] = true;

                continue;
            }

            if (UpsertKeys::hasBlank($unique)) {
                $inserts[] = ['item' => $item, 'row' => $row];

                continue;
            }

            $candidates[] = ['item' => $item, 'row' => $row, 'unique' => $unique, 'tuple' => $this->keys->tuple($unique)];
        }

        $tuples = array_column($candidates, 'tuple');

        // A key twice in one chunk: one statement can't update the same record twice (Postgres refuses it).
        if (count(array_unique($tuples)) !== count($tuples)) {
            return array_values(array_diff_key($items, $failed));
        }

        $found = $this->keys->attempt(function () use ($model, $candidates): array {
            $listed = $this->keys->find(clone $this->scope, $candidates, qualify: true);

            return [$listed, $this->keys->find($model->newQueryWithoutScopes(), array_filter($candidates, fn (array $candidate): bool => ! isset($listed[$candidate['tuple']])))];
        });

        if ($found === null) {
            return array_values(array_diff_key($items, $failed));
        }

        [$listed, $elsewhere] = $found;

        $upserts = [];

        foreach ($candidates as $candidate) {
            $exception = match (true) {
                isset($listed[$candidate['tuple']]) => null,
                isset($elsewhere[$candidate['tuple']]) => ImportRowRejectedException::existsOutsideTable($this->keys->keys),
                $byPrimaryKey => ImportRowRejectedException::notListed($primaryKey, $candidate['row'][$primaryKey]),
                default => null,
            };

            if ($exception instanceof ImportRowRejectedException) {
                $errors[] = $this->saveErrors->make($candidate['item']['line'], $candidate['item']['raw'], $exception);

                continue;
            }

            if (isset($listed[$candidate['tuple']])) {
                $upserts[] = $candidate;
            } else {
                $inserts[] = $candidate;
            }
        }

        // MySQL's ON DUPLICATE KEY UPDATE updates whichever record a row collides with on any unique index, not
        // only on the upsert keys: a row whose other unique value (a slug) another record has is left to save().
        // MySQL only, which takes any value for any column type: no lookup here for the database to refuse.
        $conflicting = $this->otherUniqueConflicts($upserts);
        $oneByOne = array_column(array_filter($upserts, fn (array $upsert): bool => isset($conflicting[$upsert['tuple']])), 'item');
        $upserts = array_values(array_filter($upserts, fn (array $upsert): bool => ! isset($conflicting[$upsert['tuple']])));

        // Written as the model would write them: only what it lets be filled, through its casts and mutators.
        [$insertRows, $inserts] = $this->rowsToWrite($inserts, true, $errors);
        [$upsertRows, $upserts] = $this->rowsToWrite($upserts, false, $errors);

        // One statement takes its columns from the first row: rows with other columns would be written askew.
        if (! $this->sameColumns($insertRows) || ! $this->sameColumns($upsertRows)) {
            return [...array_column($inserts, 'item'), ...array_column($upserts, 'item'), ...$oneByOne];
        }

        $left = $this->writeInStatements($insertRows, array_column($inserts, 'item'), fn (array $rows) => $model->newQuery()->insert($rows), $counts['created']);
        $left = [...$left, ...$this->writeInStatements($upsertRows, array_column($upserts, 'item'), fn (array $rows) => $model->newQuery()->upsert($rows, $this->keys->keys, $this->config->getUpsertColumns()), $counts['updated'], $this->upsertTimestampColumns($model))];

        return [...$left, ...$oneByOne];
    }

    /**
     * The timestamps Eloquent's upsert() adds to every row it writes.
     *
     * @return array<int, string>
     */
    protected function upsertTimestampColumns(Model $model): array
    {
        return $model->usesTimestamps() ? array_values(array_filter([$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()])) : [];
    }

    /**
     * Writes $rows in as few statements as the database takes (see StatementLimits), each in a savepoint of its
     * own. A statement that fails is split in halves and tried again, so one bad row only sends itself to be saved
     * on its own (where it gets its error), not its whole chunk. Returns the items of the rows not written.
     *
     * @param  array<int, array>  $rows
     * @param  array<int, array{line: int|string, raw: array, row: array, forced: array}>  $items  One for each row, in order.
     * @param  Closure(array<int, array>): mixed  $statement
     * @param  array<int, string>  $addedColumns  The columns $statement adds to each row, which take parameters too.
     * @return array<int, array{line: int|string, raw: array, row: array, forced: array}>
     */
    protected function writeInStatements(array $rows, array $items, Closure $statement, int &$written, array $addedColumns = []): array
    {
        if ($rows === []) {
            return [];
        }

        $connection = $this->scope->getModel()->getConnection();
        $size = StatementLimits::rowsPerStatement($connection, count(array_unique([...array_keys($rows[0]), ...$addedColumns])));
        $pending = [[array_values($rows), array_values($items)]];
        $left = [];

        while (($slice = array_shift($pending)) !== null) {
            [$sliceRows, $sliceItems] = $slice;

            if (count($sliceRows) > $size) {
                foreach (array_chunk($sliceRows, $size) as $index => $chunk) {
                    $pending[] = [$chunk, array_slice($sliceItems, $index * $size, $size)];
                }

                continue;
            }

            try {
                $connection->transaction(fn () => $statement($sliceRows));
                $written += count($sliceRows);
            } catch (Throwable $exception) {
                $this->logFallback($exception);

                if (count($sliceRows) === 1) {
                    $left[] = $sliceItems[0];

                    continue;
                }

                $half = intdiv(count($sliceRows), 2);
                array_unshift($pending, [array_slice($sliceRows, 0, $half), array_slice($sliceItems, 0, $half)], [array_slice($sliceRows, $half), array_slice($sliceItems, $half)]);
            }
        }

        return $left;
    }

    protected function logFallback(Throwable $exception): void
    {
        if ($this->fallbackLogged) {
            return;
        }

        $this->fallbackLogged = true;

        Log::warning('A fast upsert statement failed, so its rows are being saved one by one.', [
            'model' => $this->scope->getModel()::class,
            'exception' => $exception,
        ]);
    }

    /**
     * The rows to write for $candidates, and the candidates they are for: one the model refuses to fill (a
     * MassAssignmentException...) fails its own row.
     *
     * @param  array<int, ImportRowError>  $errors
     * @return array{0: array<int, array>, 1: array<int, array>}
     */
    protected function rowsToWrite(array $candidates, bool $forInsert, array &$errors): array
    {
        $rows = [];
        $kept = [];

        foreach ($candidates as $candidate) {
            try {
                $attributes = $this->attributes->for($candidate['row'], $candidate['item']['forced'], $forInsert);
            } catch (Throwable $exception) {
                $errors[] = $this->saveErrors->make($candidate['item']['line'], $candidate['item']['raw'], $exception);

                continue;
            }

            $rows[] = $forInsert ? $this->attributes->withInsertDefaults($attributes) : $attributes;
            $kept[] = $candidate;
        }

        return [$rows, $kept];
    }

    /**
     * The tuples of the $upserts that share another unique index's value with a record of another key. Values
     * are compared case and space insensitively, as a collation may; a record the database matched in some
     * other way (accents...) can't be told apart, so every row checked on that index is left to save(). Only
     * MySQL needs it: ON CONFLICT (Postgres, SQLite) targets the upsert keys, and a row colliding on another
     * index fails the statement instead. An index on an expression can't be compared at all: every row is left
     * to save() then.
     *
     * @param  array<int, array{row: array, tuple: string}>  $upserts
     * @return array<string, true>
     */
    protected function otherUniqueConflicts(array $upserts): array
    {
        $model = $this->scope->getModel();

        if ($upserts === [] || ! in_array($model->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        if ($this->uniqueIndexes->hasExpressionIndex()) {
            return array_fill_keys(array_column($upserts, 'tuple'), true);
        }

        $conflicting = [];
        $normalizedKeys = UpsertKeys::normalized($this->keys->keys);

        foreach ($this->uniqueIndexes->getColumns() as $columns) {
            if (UpsertKeys::normalized($columns) === $normalizedKeys) {
                continue;
            }

            $rows = array_filter($upserts, fn (array $upsert): bool => array_diff($columns, array_keys($upsert['row'])) === [] && ! UpsertKeys::hasBlank(array_intersect_key($upsert['row'], array_flip($columns))));

            if ($rows === []) {
                continue;
            }

            $owners = $this->owners($model, $rows, $columns);
            $matched = [];

            foreach ($rows as $row) {
                $value = UpsertKeys::looseTuple($row['row'], $columns);
                $matched[$value] = true;

                if (array_diff($owners[$value] ?? [], [$row['tuple']]) !== []) {
                    $conflicting[$row['tuple']] = true;
                }
            }

            if (array_diff_key($owners, $matched) !== []) {
                foreach ($rows as $row) {
                    $conflicting[$row['tuple']] = true;
                }
            }
        }

        return $conflicting;
    }

    /**
     * The upsert keys of the records holding the $rows' values of a unique index, by those values.
     *
     * @param  array<int, array{row: array, tuple: string}>  $rows
     * @return array<string, array<int, string>>
     */
    protected function owners(Model $model, array $rows, array $columns): array
    {
        $owners = [];

        foreach (array_chunk($rows, StatementLimits::rowsPerStatement($model->getConnection(), count($columns))) as $slice) {
            $query = $model->newQueryWithoutScopes()->where(function (Builder $query) use ($slice, $columns): void {
                foreach ($slice as $row) {
                    $query->orWhere(array_intersect_key($row['row'], array_flip($columns)));
                }
            });

            foreach ($query->toBase()->select(array_values(array_unique([...$columns, ...$this->keys->keys])))->get() as $record) {
                $owners[UpsertKeys::looseTuple((array) $record, $columns)][] = $this->keys->tuple((array) $record);
            }
        }

        return $owners;
    }

    protected function sameColumns(array $rows): bool
    {
        $columns = array_map(array_keys(...), $rows);

        return count(array_unique(array_map(serialize(...), $columns))) <= 1;
    }

    /**
     * A fast upsert relies on the database's own ON CONFLICT/ON DUPLICATE KEY handling, which only works when the
     * upsert keys match a real unique constraint. Without one, "upsert" silently degrades into plain inserts,
     * duplicating rows instead of updating them.
     */
    protected function assertUpsertKeysHaveAUniqueConstraint(): void
    {
        $normalizedKeys = UpsertKeys::normalized($this->keys->keys);

        $hasUniqueConstraint = collect($this->uniqueIndexes->getColumns())
            ->contains(fn (array $columns): bool => UpsertKeys::normalized($columns) === $normalizedKeys);

        if (! $hasUniqueConstraint) {
            throw new LogicException(sprintf(
                'Upserting [%s] requires a unique database constraint on [%s], but none was found. '.
                'Add a unique index covering exactly those columns (a partial one, with a where clause, can\'t be used), '.
                'or use upsert(fast: false) instead, otherwise rows may be silently duplicated rather than updated.',
                $this->scope->getModel()::class,
                implode(', ', $this->keys->keys),
            ));
        }
    }
}
