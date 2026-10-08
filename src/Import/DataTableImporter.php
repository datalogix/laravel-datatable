<?php

namespace Datalogix\DataTable\Import;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\Readers\ImportReader;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Throwable;

class DataTableImporter
{
    public function run(
        DataTableBuilder $builder,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        ?array $upsertKeysOverride = null,
        ?Closure $onChunkProcessed = null,
        ?Closure $onRowError = null,
    ): ImportResult {
        if ($mapping->mappedFields() === []) {
            throw new LogicException('No file columns are mapped to an importable field.');
        }

        if (($duplicates = $mapping->duplicateTargets()) !== []) {
            throw new LogicException('Multiple file columns are mapped to the same field: '.implode(', ', $duplicates).'.');
        }

        $model = $builder->query()->getModel();

        if ($config->strategy() === UpsertStrategy::Upsert && $config->isFastUpsert()) {
            $this->assertUpsertKeysHaveAUniqueConstraint($model, $upsertKeysOverride ?? $config->upsertKeys());
        }

        $connection = $model->getConnection();
        $import = fn (): ImportResult => $this->importChunks($connection, $builder, $config, $reader, $mapping, $upsertKeysOverride, $onChunkProcessed, $onRowError);

        if (! $config->isAtomic()) {
            return $import();
        }

        $connection->beginTransaction();

        try {
            $result = $import();
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        if ($result->hasErrors()) {
            $connection->rollBack();

            return $result->rolledBack();
        }

        $connection->commit();

        return $result;
    }

    /**
     * Each chunk is one transaction, so its rows commit together instead of one by one (much faster on a
     * big file), and each row runs in a savepoint of its own: a failing row only undoes itself. Without the
     * savepoint, one failing row would poison the whole transaction on Postgres and fail every row after it.
     * A fast upsert writes the chunk's valid rows in one statement instead, see upsertChunk().
     */
    protected function importChunks(
        Connection $connection,
        DataTableBuilder $builder,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        ?array $upsertKeysOverride,
        ?Closure $onChunkProcessed,
        ?Closure $onRowError,
    ): ImportResult {
        $result = new ImportResult;
        $rowNumber = 1;
        $validator = new RowValidator;
        $fastUpsert = $config->strategy() === UpsertStrategy::Upsert && $config->isFastUpsert();

        foreach ($reader->chunks($config->getChunkSize()) as $chunk) {
            $errors = [];

            $counts = $connection->transaction(function () use ($connection, $builder, $config, $mapping, $upsertKeysOverride, $validator, $chunk, $rowNumber, $fastUpsert, &$errors): array {
                $counts = ['created' => 0, 'updated' => 0];
                $valid = [];

                foreach (array_values($chunk) as $index => $rawRow) {
                    $currentRow = $rowNumber + $index + 1;
                    $castRow = $this->castRow($config, $mapping->mapRow($rawRow));
                    $messages = $validator->validate($config, $castRow);

                    if ($messages !== []) {
                        $errors[] = new ImportRowError($currentRow, $rawRow, $messages);

                        continue;
                    }

                    try {
                        $row = $config->fill($castRow);
                    } catch (Throwable $exception) {
                        $errors[] = $this->saveError($currentRow, $rawRow, $exception);

                        continue;
                    }

                    $valid[] = ['line' => $currentRow, 'raw' => $rawRow, 'row' => $row, 'forced' => array_diff_key($row, $castRow)];
                }

                if ($fastUpsert && $valid !== []) {
                    $valid = $this->upsertChunk($connection, $builder, $config, $valid, $upsertKeysOverride, $counts, $errors);
                }

                foreach ($valid as $item) {
                    try {
                        $updated = $connection->transaction(fn (): bool => $this->save($builder, $config, $item['row'], $item['forced'], $upsertKeysOverride));

                        $counts[$updated ? 'updated' : 'created']++;
                    } catch (Throwable $exception) {
                        $errors[] = $this->saveError($item['line'], $item['raw'], $exception);
                    }
                }

                return $counts;
            });

            // In file order, whichever way each row failed.
            usort($errors, static fn (ImportRowError $a, ImportRowError $b): int => $a->rowNumber <=> $b->rowNumber);

            foreach ($errors as $error) {
                $onRowError && $onRowError($error);
            }

            $rowNumber += count($chunk);
            $result = $result->withChunk(count($chunk), $counts['created'], $counts['updated'], count($errors));

            if ($onChunkProcessed) {
                $onChunkProcessed($result);
            }
        }

        return $result;
    }

    protected function saveError(int $line, array $rawRow, Throwable $exception): ImportRowError
    {
        report($exception);

        return new ImportRowError($line, $rawRow, [
            __('This row could not be saved: :reason', ['reason' => $exception->getMessage()]),
        ]);
    }

    /**
     * A fast upsert of a whole chunk in one statement, instead of a lookup and a write per row. Two queries tell
     * which keys the table lists (updates) and which exist outside of it (refused, like save() refuses them);
     * rows matched by the primary key without one are inserted. Returns the rows left for save() to write one
     * by one: all of them when the batch can't be written as one (rows with different columns, a key twice
     * in the chunk, or a statement that fails), so a bad row still only fails itself.
     *
     * @param  array<int, array{line: int, raw: array, row: array, forced: array}>  $items
     * @param  array{created: int, updated: int}  $counts
     * @param  array<int, ImportRowError>  $errors
     * @return array<int, array{line: int, raw: array, row: array, forced: array}>
     */
    protected function upsertChunk(Connection $connection, DataTableBuilder $builder, ImportConfiguration $config, array $items, ?array $upsertKeysOverride, array &$counts, array &$errors): array
    {
        $model = $builder->query()->getModel();
        $upsertKeys = $upsertKeysOverride ?? $config->upsertKeys();
        $primaryKey = $model->getKeyName();
        $byPrimaryKey = in_array($primaryKey, $upsertKeys, true);

        $inserts = [];
        $candidates = [];

        foreach ($items as $item) {
            $row = $item['row'];

            if ($byPrimaryKey && blank($row[$primaryKey] ?? null)) {
                unset($row[$primaryKey]);
                $inserts[] = ['item' => $item, 'row' => $row];

                continue;
            }

            $unique = array_intersect_key($row, array_flip($upsertKeys));

            if (count($unique) !== count($upsertKeys)) {
                return $items;
            }

            $candidates[] = ['item' => $item, 'row' => $row, 'tuple' => $this->tuple($unique, $upsertKeys)];
        }

        $tuples = array_column($candidates, 'tuple');

        // A key twice in one chunk: one statement can't update the same record twice (Postgres refuses it).
        if (count(array_unique($tuples)) !== count($tuples)) {
            return $items;
        }

        $listed = $this->existingTuples($builder->query(), $upsertKeys, $candidates, qualify: true);
        $elsewhere = $this->existingTuples($model->newQuery(), $upsertKeys, array_filter($candidates, fn (array $candidate): bool => ! isset($listed[$candidate['tuple']])));

        $upserts = [];

        foreach ($candidates as $candidate) {
            $exception = match (true) {
                isset($listed[$candidate['tuple']]) => null,
                isset($elsewhere[$candidate['tuple']]) => new LogicException('A record with the same ['.implode(', ', $upsertKeys).'] already exists outside of this data table, so it was not overwritten.'),
                $byPrimaryKey => new LogicException(__('No record with [:key] :value is listed in this table.', ['key' => $primaryKey, 'value' => $candidate['row'][$primaryKey]])),
                default => null,
            };

            if ($exception) {
                $errors[] = $this->saveError($candidate['item']['line'], $candidate['item']['raw'], $exception);

                continue;
            }

            $upserts[] = $candidate + ['updated' => isset($listed[$candidate['tuple']])];
        }

        $insertRows = array_map(fn (array $insert): array => $this->withTimestamps($model, $insert['row']), $inserts);
        $upsertRows = array_map(fn (array $upsert): array => $this->withTimestamps($model, $upsert['row']), $upserts);
        $pending = [...array_column($inserts, 'item'), ...array_column($upserts, 'item')];

        // One statement takes its columns from the first row: rows with other columns would be written askew.
        if (! $this->sameColumns($insertRows) || ! $this->sameColumns($upsertRows)) {
            return $pending;
        }

        try {
            $connection->transaction(function () use ($model, $insertRows, $upsertRows, $upsertKeys, $config): void {
                if ($insertRows !== []) {
                    $model->newQuery()->insert($insertRows);
                }

                if ($upsertRows !== []) {
                    $model->newQuery()->upsert($upsertRows, $upsertKeys, $config->upsertColumns());
                }
            });
        } catch (Throwable) {
            return $pending;
        }

        $updated = count(array_filter($upserts, fn (array $upsert): bool => $upsert['updated']));

        $counts['updated'] += $updated;
        $counts['created'] += count($inserts) + count($upserts) - $updated;

        return [];
    }

    protected function tuple(array $values, array $keys): string
    {
        return json_encode(array_map(static fn (string $key): string => (string) $values[$key], $keys));
    }

    /**
     * The key tuples among $candidates that $query finds, as tuple() strings.
     *
     * @return array<string, true>
     */
    protected function existingTuples(Builder $query, array $keys, array $candidates, bool $qualify = false): array
    {
        if ($candidates === []) {
            return [];
        }

        $columns = array_map(fn (string $key): string => $qualify ? $query->qualifyColumn($key) : $key, $keys);

        $query->where(function (Builder $query) use ($candidates, $columns, $keys): void {
            foreach ($candidates as $candidate) {
                $query->orWhere(array_combine($columns, array_map(fn (string $key) => $candidate['row'][$key], $keys)));
            }
        });

        $found = [];

        foreach ($query->toBase()->get($columns) as $record) {
            $found[$this->tuple((array) $record, $keys)] = true;
        }

        return $found;
    }

    protected function sameColumns(array $rows): bool
    {
        $columns = array_map(static fn (array $row): array => array_keys($row), $rows);

        return count(array_unique(array_map('serialize', $columns))) <= 1;
    }

    /**
     * fast-upsert relies on the database's own ON CONFLICT/ON DUPLICATE KEY
     * handling, which only works correctly when $upsertKeys actually matches
     * a real unique constraint. Without one, "upsert" silently degrades into
     * plain inserts, duplicating rows instead of updating them.
     */
    protected function assertUpsertKeysHaveAUniqueConstraint(Model $model, array $upsertKeys): void
    {
        $normalizedKeys = collect($upsertKeys)->map(fn (string $column) => strtolower($column))->sort()->values()->all();

        $hasUniqueConstraint = collect($model->getConnection()->getSchemaBuilder()->getIndexes($model->getTable()))
            ->contains(function (array $index) use ($normalizedKeys): bool {
                if (! $index['unique'] && ! $index['primary']) {
                    return false;
                }

                $columns = collect($index['columns'])->map(fn (string $column) => strtolower($column))->sort()->values()->all();

                return $columns === $normalizedKeys;
            });

        if (! $hasUniqueConstraint) {
            throw new LogicException(sprintf(
                'Upserting [%s] requires a unique database constraint on [%s], but none was found. '.
                'Add a unique index covering exactly those columns, or use upsert(fast: false) instead, '.
                'otherwise rows may be silently duplicated rather than updated.',
                $model::class,
                implode(', ', $upsertKeys),
            ));
        }
    }

    protected function castRow(ImportConfiguration $config, array $mappedRow): array
    {
        $cast = [];

        foreach ($mappedRow as $field => $value) {
            $importField = $config->findField($field);
            $cast[$field] = $importField ? $importField->cast($value) : $value;
        }

        return $cast;
    }

    /**
     * Looks rows up through the builder's own query(), so an import can only update what the table
     * lists: with a table scoped by modifyQueryUsing()/for(), a row matching another tenant's record
     * must not overwrite it. Writes go through the model directly, since a query's where clauses
     * don't carry over to inserts anyway: see ImportConfiguration::fillUsing() for that.
     *
     * $forced holds the attributes fillUsing() added: they come from the developer, not the file, and
     * are typically scope columns like team_id that a model rightly keeps out of $fillable.
     */
    protected function save(DataTableBuilder $builder, ImportConfiguration $config, array $row, array $forced, ?array $upsertKeysOverride): bool
    {
        $model = $builder->query()->getModel();

        if ($config->strategy() !== UpsertStrategy::Upsert) {
            $this->persist($model->newInstance(), $row, $forced);

            return false;
        }

        $upsertKeys = $upsertKeysOverride ?? $config->upsertKeys();
        $primaryKey = $model->getKeyName();
        $byPrimaryKey = in_array($primaryKey, $upsertKeys, true);

        // Matched by the primary key, a row without one is a new record: the database gives it its key.
        if ($byPrimaryKey && blank($row[$primaryKey] ?? null)) {
            unset($row[$primaryKey], $forced[$primaryKey]);

            if ($config->isFastUpsert()) {
                $model->newQuery()->insert([$this->withTimestamps($model, $row)]);
            } else {
                $this->persist($model->newInstance(), $row, $forced);
            }

            return false;
        }

        $unique = array_intersect_key($row, array_flip($upsertKeys));

        if (count($unique) !== count($upsertKeys)) {
            throw new LogicException('The configured upsert key(s) ['.implode(', ', $upsertKeys).'] were not present in this row after column mapping.');
        }

        $query = $builder->query();
        $key = $query->where(array_combine(array_map($query->qualifyColumn(...), array_keys($unique)), $unique))
            ->value($model->getQualifiedKeyName());

        if ($key === null && $model->newQuery()->where($unique)->exists()) {
            throw new LogicException('A record with the same ['.implode(', ', array_keys($unique)).'] already exists outside of this data table, so it was not overwritten.');
        }

        // A key the table doesn't have is no record to update, and not one to create with a key of the file's choosing.
        if ($key === null && $byPrimaryKey) {
            throw new LogicException(__('No record with [:key] :value is listed in this table.', ['key' => $primaryKey, 'value' => $row[$primaryKey]]));
        }

        if ($config->isFastUpsert()) {
            $model->newQuery()->upsert([$this->withTimestamps($model, $row)], $upsertKeys, $config->upsertColumns());

            return $key !== null;
        }

        if ($key === null) {
            $this->persist($model->newInstance(), $row, $forced);

            return false;
        }

        $this->persist($model->newQuery()->whereKey($key)->firstOrFail(), array_diff_key($row, $unique), array_diff_key($forced, $unique));

        return true;
    }

    /**
     * The timestamps a model sets on save, for a row written without the model (fast upsert).
     */
    protected function withTimestamps(Model $model, array $row): array
    {
        if ($model->usesTimestamps()) {
            $now = $model->freshTimestamp();
            $row[$model->getCreatedAtColumn()] ??= $now;
            $row[$model->getUpdatedAtColumn()] ??= $now;
        }

        return $row;
    }

    protected function persist(Model $record, array $row, array $forced): void
    {
        $record->fill(array_diff_key($row, $forced))->forceFill($forced)->save();
    }
}
