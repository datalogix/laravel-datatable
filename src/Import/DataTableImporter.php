<?php

namespace Datalogix\DataTable\Import;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Datalogix\DataTable\Import\Readers\ImportReader;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use LogicException;
use Throwable;

class DataTableImporter
{
    /**
     * Whether a save failure was reported already in this import: one is enough to look into, a file with
     * thousands of rows failing the same way would otherwise send thousands of reports.
     */
    protected bool $saveFailureReported = false;

    /**
     * The field of each mapped name, looked up once per import rather than once per row and field.
     *
     * @var array<string, ImportField|null>
     */
    protected array $fields = [];

    /**
     * The unique indexes of the table a fast upsert writes to, looked up once per import.
     */
    protected ?UniqueIndexes $uniqueIndexes = null;

    public function run(
        DataTableBuilder $builder,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        ?Closure $onChunkProcessed = null,
        ?Closure $onRowError = null,
    ): ImportResult {
        $this->saveFailureReported = false;
        $this->fields = [];
        $this->uniqueIndexes = null;

        if ($mapping->mappedFields() === []) {
            throw new LogicException('No file columns are mapped to an importable field.');
        }

        if (($duplicates = $mapping->duplicateTargets()) !== []) {
            throw new LogicException('Multiple file columns are mapped to the same field: '.implode(', ', $duplicates).'.');
        }

        // The table's query, built (and its modifyQueryUsing() run) once for the whole import.
        $scope = $builder->query();
        $model = $scope->getModel();

        if ($config->strategy() === UpsertStrategy::Upsert && $config->isFastUpsert()) {
            $this->uniqueIndexes = UniqueIndexes::for($model);
            $this->assertUpsertKeysHaveAUniqueConstraint($model, $config->upsertKeys());
        }

        $connection = $model->getConnection();
        $import = fn (): ImportResult => $this->importChunks($connection, $scope, $config, $reader, $mapping, $onChunkProcessed, $onRowError);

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
        Builder $scope,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        ?Closure $onChunkProcessed,
        ?Closure $onRowError,
    ): ImportResult {
        $result = new ImportResult;
        $rowNumber = 1;
        $validator = new RowValidator;
        $fastUpsert = $config->strategy() === UpsertStrategy::Upsert && $config->isFastUpsert();

        foreach ($reader->chunks($config->getChunkSize()) as $chunk) {
            $errors = [];

            // A reader may key a chunk by the rows' numbers in the file; a plain list is counted along.
            $rowNumbers = array_is_list($chunk) ? null : array_keys($chunk);

            $counts = $connection->transaction(function () use ($connection, $scope, $config, $mapping, $validator, $chunk, $rowNumber, $rowNumbers, $fastUpsert, &$errors): array {
                $counts = ['created' => 0, 'updated' => 0];
                $valid = [];

                foreach (array_values($chunk) as $index => $rawRow) {
                    $currentRow = $rowNumbers[$index] ?? $rowNumber + $index + 1;

                    // A castUsing() that can't make sense of a value fails its row, not the import.
                    try {
                        $castRow = $this->castRow($config, $mapping->mapRow($rawRow));
                    } catch (Throwable $exception) {
                        $errors[] = $this->saveError($currentRow, $rawRow, $exception);

                        continue;
                    }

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

                    $valid[] = ['line' => $currentRow, 'raw' => $rawRow, 'row' => $row, 'forced' => $this->forced($row, $castRow)];
                }

                if ($fastUpsert && $valid !== []) {
                    $valid = $this->upsertChunk($connection, $scope, $config, $valid, $counts, $errors);
                }

                foreach ($valid as $item) {
                    try {
                        $updated = $connection->transaction(fn (): bool => $this->save($scope, $config, $item['row'], $item['forced']));

                        $counts[$updated ? 'updated' : 'created']++;
                    } catch (Throwable $exception) {
                        $errors[] = $this->saveError($item['line'], $item['raw'], $exception);
                    }
                }

                return $counts;
            });

            // In file order, whichever way each row failed ("Sheet2!5" comes after the rows of the first sheet).
            $order = $rowNumbers === null ? null : array_flip(array_map('strval', $rowNumbers));
            usort($errors, static fn (ImportRowError $a, ImportRowError $b): int => $order === null
                ? $a->rowNumber <=> $b->rowNumber
                : $order[(string) $a->rowNumber] <=> $order[(string) $b->rowNumber]);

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

    /**
     * What fillUsing() added to the row: it comes from the code, not the file. A value it changes for one of the
     * file's fields is filled like the file's own: a fillUsing() that trims every value must not open the model's
     * guarded attributes to the file. A value to force whatever the file says is left out of the fields (except()).
     */
    protected function forced(array $row, array $castRow): array
    {
        return array_diff_key($row, $castRow);
    }

    /**
     * The row's error for the report the user downloads. A database error says no more than that: its message
     * holds the SQL, table and column names and other rows' values, which are not the user's to read (the log
     * has it all). Any other exception (thrown by fillUsing(), a model event...) is meant to explain itself.
     */
    protected function saveError(int|string $line, array $rawRow, Throwable $exception): ImportRowError
    {
        if (! $exception instanceof ImportRowRejectedException && ! $this->saveFailureReported) {
            $this->saveFailureReported = true;

            report($exception);
        }

        return new ImportRowError($line, $rawRow, [
            $exception instanceof QueryException
                ? __('This row could not be saved: the database refused it.')
                : __('This row could not be saved: :reason', ['reason' => $exception->getMessage()]),
        ]);
    }

    protected function existsOutsideTable(array $keys): ImportRowRejectedException
    {
        return new ImportRowRejectedException(__('A record with the same [:keys] already exists outside of this data table, so it was not overwritten.', ['keys' => implode(', ', $keys)]));
    }

    protected function notListed(string $key, mixed $value): ImportRowRejectedException
    {
        return new ImportRowRejectedException(__('No record with [:key] :value is listed in this table.', ['key' => $key, 'value' => $value]));
    }

    /**
     * A fast upsert of a whole chunk in one statement, instead of a lookup and a write per row. Two queries tell
     * which keys the table lists (updates) and which exist outside of it (refused, like save() refuses them);
     * rows matched by the primary key without one are inserted. Returns the rows left for save() to write one
     * by one: all of them but those already failed when the batch can't be written as one (rows with different
     * columns, a key twice in the chunk, or a statement that fails), so a bad row still only fails itself.
     *
     * Only a key found as it is in the table is updated. Any other row is inserted, never upserted: a key the
     * database takes for one it has ("SECRET" for "secret" under a case-insensitive collation, maybe another
     * tenant's) then fails the insert on its unique constraint, and save() looks that row up the database's way.
     *
     * @param  array<int, array{line: int|string, raw: array, row: array, forced: array}>  $items
     * @param  array{created: int, updated: int}  $counts
     * @param  array<int, ImportRowError>  $errors
     * @return array<int, array{line: int|string, raw: array, row: array, forced: array}>
     */
    protected function upsertChunk(Connection $connection, Builder $scope, ImportConfiguration $config, array $items, array &$counts, array &$errors): array
    {
        $model = $scope->getModel();
        $upsertKeys = $config->upsertKeys();
        $primaryKey = $model->getKeyName();
        $byPrimaryKey = in_array($primaryKey, $upsertKeys, true);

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

            if (count(array_intersect_key($row, array_flip($upsertKeys))) !== count($upsertKeys)) {
                return array_values(array_diff_key($items, $failed));
            }

            try {
                $unique = $this->storedKeys($model, $row, $item['forced'], $upsertKeys);
            } catch (Throwable $exception) {
                $errors[] = $this->saveError($item['line'], $item['raw'], $exception);
                $failed[$index] = true;

                continue;
            }

            if ($this->hasBlankKey($unique)) {
                $inserts[] = ['item' => $item, 'row' => $row];

                continue;
            }

            $candidates[] = ['item' => $item, 'row' => $row, 'unique' => $unique, 'tuple' => $this->tuple($model, $unique, $upsertKeys)];
        }

        $tuples = array_column($candidates, 'tuple');

        // A key twice in one chunk: one statement can't update the same record twice (Postgres refuses it).
        if (count(array_unique($tuples)) !== count($tuples)) {
            return array_values(array_diff_key($items, $failed));
        }

        $listed = $this->existingTuples(clone $scope, $upsertKeys, $candidates, qualify: true);
        $elsewhere = $this->existingTuples($model->newQueryWithoutScopes(), $upsertKeys, array_filter($candidates, fn (array $candidate): bool => ! isset($listed[$candidate['tuple']])));

        $upserts = [];

        foreach ($candidates as $candidate) {
            $exception = match (true) {
                isset($listed[$candidate['tuple']]) => null,
                isset($elsewhere[$candidate['tuple']]) => $this->existsOutsideTable($upsertKeys),
                $byPrimaryKey => $this->notListed($primaryKey, $candidate['row'][$primaryKey]),
                default => null,
            };

            if ($exception) {
                $errors[] = $this->saveError($candidate['item']['line'], $candidate['item']['raw'], $exception);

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
        $conflicting = $this->otherUniqueConflicts($model, $upserts, $upsertKeys);
        $oneByOne = array_column(array_filter($upserts, fn (array $upsert): bool => isset($conflicting[$upsert['tuple']])), 'item');
        $upserts = array_values(array_filter($upserts, fn (array $upsert): bool => ! isset($conflicting[$upsert['tuple']])));

        // Written as the model would write them: only what it lets be filled, through its casts and mutators.
        [$insertRows, $inserts] = $this->fastWrites($model, $inserts, $upsertKeys, true, $errors);
        [$upsertRows, $upserts] = $this->fastWrites($model, $upserts, $upsertKeys, false, $errors);

        $pending = [...array_column($inserts, 'item'), ...array_column($upserts, 'item'), ...$oneByOne];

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

        $counts['updated'] += count($upserts);
        $counts['created'] += count($inserts);

        return $oneByOne;
    }

    /**
     * The rows to write for $candidates, and the candidates they are for: one the model refuses to fill (a
     * MassAssignmentException...) fails its own row.
     *
     * @param  array<int, ImportRowError>  $errors
     * @return array{0: array<int, array>, 1: array<int, array>}
     */
    protected function fastWrites(Model $model, array $candidates, array $upsertKeys, bool $forInsert, array &$errors): array
    {
        $rows = [];
        $kept = [];

        foreach ($candidates as $candidate) {
            try {
                $attributes = $this->fastAttributes($model, $candidate['row'], $candidate['item']['forced'], $upsertKeys, $forInsert);
            } catch (Throwable $exception) {
                $errors[] = $this->saveError($candidate['item']['line'], $candidate['item']['raw'], $exception);

                continue;
            }

            $rows[] = $forInsert ? $this->withInsertDefaults($model, $attributes) : $attributes;
            $kept[] = $candidate;
        }

        return [$rows, $kept];
    }

    /**
     * A blank key matches no record: looked up, it would be "where key is null", any record without one.
     */
    protected function hasBlankKey(array $unique): bool
    {
        foreach ($unique as $value) {
            if (blank($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The key values as one string, an integer key's in its canonical form: the database takes "007" for 7, so the
     * row's "007" must match the 7 it gives back.
     */
    protected function tuple(Model $model, array $values, array $keys): string
    {
        return json_encode(array_map(fn (string $key): string => $this->isIntegerKey($model, $key) && is_string($values[$key]) && preg_match('/^\s*[+-]?\d+\s*$/', $values[$key]) === 1
            ? (string) (int) $values[$key]
            : (string) $values[$key], $keys));
    }

    protected function isIntegerKey(Model $model, string $key): bool
    {
        return ($key === $model->getKeyName() && in_array($model->getKeyType(), ['int', 'integer'], true))
            || $model->hasCast($key, ['int', 'integer']);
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
                $query->orWhere(array_combine($columns, array_map(fn (string $key) => $candidate['unique'][$key], $keys)));
            }
        });

        $found = [];

        // select() rather than get($columns), which a query() with its own select() would ignore.
        foreach ($query->toBase()->select($columns)->get() as $record) {
            $found[$this->tuple($query->getModel(), (array) $record, $keys)] = true;
        }

        return $found;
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
    protected function otherUniqueConflicts(Model $model, array $upserts, array $upsertKeys): array
    {
        if ($upserts === [] || ! in_array($model->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        if ($this->uniqueIndexes?->hasExpressionIndex()) {
            return array_fill_keys(array_column($upserts, 'tuple'), true);
        }

        $conflicting = [];
        $normalizedKeys = $this->normalizedColumns($upsertKeys);

        foreach ($this->uniqueIndexes?->columns() ?? [] as $columns) {
            if ($this->normalizedColumns($columns) === $normalizedKeys) {
                continue;
            }

            $rows = array_filter($upserts, fn (array $upsert): bool => array_diff($columns, array_keys($upsert['row'])) === [] && ! $this->hasBlankKey(array_intersect_key($upsert['row'], array_flip($columns))));

            if ($rows === []) {
                continue;
            }

            $query = $model->newQueryWithoutScopes()->where(function (Builder $query) use ($rows, $columns): void {
                foreach ($rows as $row) {
                    $query->orWhere(array_intersect_key($row['row'], array_flip($columns)));
                }
            });

            $owners = [];

            foreach ($query->toBase()->select(array_values(array_unique([...$columns, ...$upsertKeys])))->get() as $record) {
                $owners[$this->looseTuple((array) $record, $columns)][] = $this->tuple($model, (array) $record, $upsertKeys);
            }

            $matched = [];

            foreach ($rows as $row) {
                $value = $this->looseTuple($row['row'], $columns);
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

    protected function looseTuple(array $values, array $keys): string
    {
        return json_encode(array_map(static fn (string $key): string => mb_strtolower(trim((string) $values[$key])), $keys));
    }

    /**
     * @return array<int, string>
     */
    protected function normalizedColumns(array $columns): array
    {
        $columns = array_map(strtolower(...), $columns);
        sort($columns);

        return $columns;
    }

    /**
     * What a fast upsert writes for $row: what the model would save, filled (only its fillable attributes, but
     * all of what fillUsing() forced) and through its casts and mutators, the upsert keys included. A record
     * updated gets none of the model's default attributes: they are no value of the file's.
     */
    protected function fastAttributes(Model $model, array $row, array $forced, array $upsertKeys, bool $forInsert): array
    {
        $record = $model->newInstance();

        if (! $forInsert) {
            $record->setRawAttributes([]);
        }

        $record->fill(array_diff_key($row, $forced))->forceFill($forced);

        return [...$record->getAttributes(), ...$this->storedKeys($model, $row, $forced, $upsertKeys)];
    }

    /**
     * The upsert keys of $row as the model stores them (a mutator lowercasing an email...), so a record is looked
     * up by the value it was saved with. A key the model won't fill (the primary key, say) is taken as it is.
     */
    protected function storedKeys(Model $model, array $row, array $forced, array $upsertKeys): array
    {
        $keys = array_flip($upsertKeys);
        $record = $model->newInstance()->setRawAttributes([]);

        $record->fill(array_intersect_key(array_diff_key($row, $forced), $keys))->forceFill(array_intersect_key($forced, $keys));

        $stored = array_intersect_key($record->getAttributes(), $keys);

        // In the order of $upsertKeys, as tuple() and the lookups expect.
        return array_merge(array_intersect_key($keys, $row), array_intersect_key($row, $keys), $stored);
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
        $normalizedKeys = $this->normalizedColumns($upsertKeys);

        $hasUniqueConstraint = collect($this->uniqueIndexes?->columns() ?? [])
            ->contains(fn (array $columns): bool => $this->normalizedColumns($columns) === $normalizedKeys);

        if (! $hasUniqueConstraint) {
            throw new LogicException(sprintf(
                'Upserting [%s] requires a unique database constraint on [%s], but none was found. '.
                'Add a unique index covering exactly those columns (a partial one, with a where clause, can\'t be used), '.
                'or use upsert(fast: false) instead, otherwise rows may be silently duplicated rather than updated.',
                $model::class,
                implode(', ', $upsertKeys),
            ));
        }
    }

    protected function castRow(ImportConfiguration $config, array $mappedRow): array
    {
        $cast = [];

        foreach ($mappedRow as $field => $value) {
            if (! array_key_exists($field, $this->fields)) {
                $this->fields[$field] = $config->findField($field);
            }

            $importField = $this->fields[$field];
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
    protected function save(Builder $scope, ImportConfiguration $config, array $row, array $forced): bool
    {
        $model = $scope->getModel();

        if ($config->strategy() !== UpsertStrategy::Upsert) {
            $this->persist($model->newInstance(), $row, $forced);

            return false;
        }

        $upsertKeys = $config->upsertKeys();
        $primaryKey = $model->getKeyName();
        $byPrimaryKey = in_array($primaryKey, $upsertKeys, true);

        // Matched by the primary key, a row without one is a new record: the database gives it its key.
        if ($byPrimaryKey && blank($row[$primaryKey] ?? null)) {
            unset($row[$primaryKey], $forced[$primaryKey]);

            $this->create($model, $config, $row, $forced, $upsertKeys);

            return false;
        }

        if (count(array_intersect_key($row, array_flip($upsertKeys))) !== count($upsertKeys)) {
            throw new LogicException('The configured upsert key(s) ['.implode(', ', $upsertKeys).'] were not present in this row after column mapping.');
        }

        $unique = $this->storedKeys($model, $row, $forced, $upsertKeys);

        if ($this->hasBlankKey($unique)) {
            $this->create($model, $config, $row, $forced, $upsertKeys);

            return false;
        }

        $query = clone $scope;
        $key = $query->where(array_combine(array_map($query->qualifyColumn(...), array_keys($unique)), $unique))
            ->value($model->getQualifiedKeyName());

        // Without scopes: a soft-deleted record (or one a global scope hides) holds its key all the same.
        if ($key === null && $model->newQueryWithoutScopes()->where($unique)->exists()) {
            throw $this->existsOutsideTable(array_keys($unique));
        }

        // A key the table doesn't have is no record to update, and not one to create with a key of the file's choosing.
        if ($key === null && $byPrimaryKey) {
            throw $this->notListed($primaryKey, $row[$primaryKey]);
        }

        if ($key === null) {
            $this->create($model, $config, $row, $forced, $upsertKeys);

            return false;
        }

        // By the key found rather than an upsert, which on MySQL may update a record matched by another unique index.
        if ($config->isFastUpsert()) {
            $attributes = array_diff_key($this->fastAttributes($model, $row, $forced, $upsertKeys, forInsert: false), $unique);
            $columns = $config->upsertColumns();

            $attributes = $columns === null ? $attributes : array_intersect_key($attributes, array_flip($columns));

            if ($attributes !== [] || $model->usesTimestamps()) {
                $model->newQuery()->whereKey($key)->update($attributes);
            }

            return true;
        }

        $row = array_diff_key($row, $unique);
        $forced = array_diff_key($forced, $unique);

        if (($columns = $config->upsertColumns()) !== null) {
            $row = array_intersect_key($row, array_flip($columns));
            $forced = array_intersect_key($forced, array_flip($columns));
        }

        $this->persist($model->newQuery()->whereKey($key)->firstOrFail(), $row, $forced);

        return true;
    }

    protected function create(Model $model, ImportConfiguration $config, array $row, array $forced, array $upsertKeys): void
    {
        if ($config->isFastUpsert()) {
            $model->newQuery()->insert([$this->withInsertDefaults($model, $this->fastAttributes($model, $row, $forced, $upsertKeys, forInsert: true))]);
        } else {
            $this->persist($model->newInstance(), $row, $forced);
        }
    }

    /**
     * The unique ids (HasUuids, HasUlids) and timestamps a model sets on create, for a row inserted without the
     * model (fast upsert).
     */
    protected function withInsertDefaults(Model $model, array $row): array
    {
        if ($model->usesUniqueIds()) {
            foreach ($model->uniqueIds() as $column) {
                $row[$column] ??= $model->newUniqueId();
            }
        }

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
