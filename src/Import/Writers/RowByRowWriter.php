<?php

namespace Datalogix\DataTable\Import\Writers;

use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Import\SaveErrors;
use Datalogix\DataTable\Import\UpsertStrategy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Throwable;

/**
 * Saves rows one at a time, each in a savepoint of its own: a failing row only undoes itself. Without the
 * savepoint, one failing row would poison the whole transaction on Postgres and fail every row after it.
 *
 * Rows are looked up through the builder's own query(), so an import can only update what the table lists: with
 * a table scoped by modifyQueryUsing()/for(), a row matching another tenant's record must not overwrite it.
 * Writes go through the model directly, since a query's where clauses don't carry over to inserts anyway: see
 * ImportConfiguration::fillUsing() for that.
 */
class RowByRowWriter
{
    protected ?UpsertKeys $keys = null;

    protected ?FastAttributes $fast = null;

    public function __construct(protected Builder $scope, protected ImportConfiguration $config, protected SaveErrors $saveErrors)
    {
        if ($config->getStrategy() === UpsertStrategy::Upsert) {
            $this->keys = new UpsertKeys($scope->getModel(), $config->getUpsertKeys());
            $this->fast = $config->isFastUpsert() ? new FastAttributes($this->keys) : null;
        }
    }

    /**
     * @param  array<int, array{line: int|string, raw: array, row: array, forced: array}>  $items
     * @param  array{created: int, updated: int}  $counts
     * @param  array<int, ImportRowError>  $errors
     */
    public function write(array $items, array &$counts, array &$errors): void
    {
        $listed = $this->listedKeys($items);
        $connection = $this->scope->getModel()->getConnection();

        foreach ($items as $item) {
            try {
                $updated = $connection->transaction(function () use ($item, &$listed): bool {
                    return $this->save($item['row'], $item['forced'], $listed);
                });

                $counts[$updated ? 'updated' : 'created']++;
            } catch (Throwable $exception) {
                $errors[] = $this->saveErrors->make($item['line'], $item['raw'], $exception);
            }
        }
    }

    /**
     * The keys of the records the chunk's rows update, looked up for the whole chunk in a query or two rather than
     * in one per row, as tuple() => key. Only a key found as it is in the table: any other row (a new record, a
     * key the database takes for one it has under its collation, a key several records share) is looked up on its
     * own, the database's way, and so is every row when the database refuses a value of the chunk. The record
     * itself is read when its row is saved, after the rows before it: one of them may have changed it.
     *
     * @param  array<int, array{line: int|string, raw: array, row: array, forced: array}>  $items
     * @return array<string, mixed>
     */
    protected function listedKeys(array $items): array
    {
        if (! $this->keys instanceof UpsertKeys) {
            return [];
        }

        $model = $this->scope->getModel();
        $candidates = [];

        foreach ($items as $item) {
            $row = $item['row'];

            if (($this->keys->includesPrimaryKey() && blank($row[$model->getKeyName()] ?? null)) || ! $this->keys->presentIn($row)) {
                continue;
            }

            try {
                $unique = $this->keys->stored($row, $item['forced']);
            } catch (Throwable) {
                // save() fails the row the same way.
                continue;
            }

            if (! UpsertKeys::hasBlank($unique)) {
                $candidates[] = ['unique' => $unique];
            }
        }

        $found = $this->keys->attempt(fn (): array => $this->keys->find(clone $this->scope, $candidates, qualify: true)) ?? [];

        return array_map(
            static fn (array $keys): mixed => $keys[0],
            array_filter($found, static fn (array $keys): bool => count(array_unique($keys)) === 1),
        );
    }

    /**
     * $forced holds the attributes fillUsing() added: they come from the developer, not the file, and are
     * typically scope columns like team_id that a model rightly keeps out of $fillable.
     *
     * @param  array<string, mixed>  $listed
     */
    protected function save(array $row, array $forced, array &$listed): bool
    {
        $model = $this->scope->getModel();

        if (! $this->keys instanceof UpsertKeys) {
            $this->persist($model->newInstance(), $row, $forced);

            return false;
        }

        $primaryKey = $model->getKeyName();
        $byPrimaryKey = $this->keys->includesPrimaryKey();

        // Matched by the primary key, a row without one is a new record: the database gives it its key.
        if ($byPrimaryKey && blank($row[$primaryKey] ?? null)) {
            unset($row[$primaryKey], $forced[$primaryKey]);

            $this->create($row, $forced);

            return false;
        }

        if (! $this->keys->presentIn($row)) {
            throw new LogicException('The configured upsert key(s) ['.implode(', ', $this->keys->keys).'] were not present in this row after column mapping.');
        }

        $unique = $this->keys->stored($row, $forced);

        if (UpsertKeys::hasBlank($unique)) {
            $this->create($row, $forced);

            return false;
        }

        // Used once: a second row of the chunk with the same key looks it up again, after the first one's write.
        $tuple = $this->keys->tuple($unique);
        $key = $listed[$tuple] ?? null;
        unset($listed[$tuple]);

        if ($key === null) {
            $query = clone $this->scope;
            $key = $query->where(array_combine(array_map($query->qualifyColumn(...), array_keys($unique)), $unique))
                ->value($model->getQualifiedKeyName());
        }

        // Without scopes: a soft-deleted record (or one a global scope hides) holds its key all the same.
        if ($key === null && $model->newQueryWithoutScopes()->where($unique)->exists()) {
            throw ImportRowRejectedException::existsOutsideTable(array_keys($unique));
        }

        // A key the table doesn't have is no record to update, and not one to create with a key of the file's choosing.
        if ($key === null && $byPrimaryKey) {
            throw ImportRowRejectedException::notListed($primaryKey, $row[$primaryKey]);
        }

        if ($key === null) {
            $this->create($row, $forced);

            return false;
        }

        // By the key found rather than an upsert, which on MySQL may update a record matched by another unique index.
        if ($this->fast instanceof FastAttributes) {
            $attributes = array_diff_key($this->fast->for($row, $forced, forInsert: false), $unique);
            $columns = $this->config->getUpsertColumns();

            $attributes = $columns === null ? $attributes : array_intersect_key($attributes, array_flip($columns));

            if ($attributes !== [] || $model->usesTimestamps()) {
                $model->newQuery()->whereKey($key)->update($attributes);
            }

            return true;
        }

        $row = array_diff_key($row, $unique);
        $forced = array_diff_key($forced, $unique);

        if (($columns = $this->config->getUpsertColumns()) !== null) {
            $row = array_intersect_key($row, array_flip($columns));
            $forced = array_intersect_key($forced, array_flip($columns));
        }

        $this->persist($model->newQuery()->whereKey($key)->firstOrFail(), $row, $forced);

        return true;
    }

    protected function create(array $row, array $forced): void
    {
        $model = $this->scope->getModel();

        if ($this->fast instanceof FastAttributes) {
            $model->newQuery()->insert([$this->fast->withInsertDefaults($this->fast->for($row, $forced, forInsert: true))]);
        } else {
            $this->persist($model->newInstance(), $row, $forced);
        }
    }

    protected function persist(Model $record, array $row, array $forced): void
    {
        $record->fill(array_diff_key($row, $forced))->forceFill($forced)->save();
    }
}
