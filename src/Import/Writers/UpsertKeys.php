<?php

namespace Datalogix\DataTable\Import\Writers;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * The columns an upsert matches records by, and how a row's values for them are compared with the ones the
 * database gives back.
 */
class UpsertKeys
{
    /**
     * @param  array<int, string>  $keys
     */
    public function __construct(public readonly Model $model, public readonly array $keys) {}

    public function includesPrimaryKey(): bool
    {
        return in_array($this->model->getKeyName(), $this->keys, true);
    }

    /**
     * Whether $row has a value (blank or not) for every key.
     */
    public function presentIn(array $row): bool
    {
        return count(array_intersect_key($row, array_flip($this->keys))) === count($this->keys);
    }

    /**
     * The keys of $row as the model stores them (a mutator lowercasing an email...), so a record is looked up by
     * the value it was saved with. A key the model won't fill (the primary key, say) is taken as it is.
     */
    public function stored(array $row, array $forced): array
    {
        $keys = array_flip($this->keys);
        $record = $this->model->newInstance()->setRawAttributes([]);

        $record->fill(array_intersect_key(array_diff_key($row, $forced), $keys))->forceFill(array_intersect_key($forced, $keys));

        $stored = array_intersect_key($record->getAttributes(), $keys);

        // In the order of the keys, as tuple() and the lookups expect.
        return array_merge(array_intersect_key($keys, $row), array_intersect_key($row, $keys), $stored);
    }

    /**
     * A blank key matches no record: looked up, it would be "where key is null", any record without one.
     */
    public static function hasBlank(array $values): bool
    {
        foreach ($values as $value) {
            if (blank($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The key values as one string, an integer key's in its canonical form: the database takes "007" for 7, so the
     * row's "007" must match the 7 it gives back. Serialized rather than JSON-encoded, which fails on a binary value
     * (a UUID stored as bytes) and would make every such key the same.
     */
    public function tuple(array $values): string
    {
        return serialize(array_map(fn (string $key): string => $this->isIntegerKey($key) && is_string($values[$key]) && preg_match('/^\s*[+-]?\d+\s*$/', $values[$key]) === 1
            ? (string) (int) $values[$key]
            : (string) $values[$key], $this->keys));
    }

    protected function isIntegerKey(string $key): bool
    {
        return ($key === $this->model->getKeyName() && in_array($this->model->getKeyType(), ['int', 'integer'], true))
            || $this->model->hasCast($key, ['int', 'integer']);
    }

    /**
     * The records $query finds among the $candidates' key values, as tuple() => the primary keys of the records
     * with those values. Looked up a statement's worth of candidates at a time.
     *
     * @param  array<int, array{unique: array}>  $candidates
     * @return array<string, array<int, mixed>>
     */
    public function find(Builder $query, array $candidates, bool $qualify = false): array
    {
        if ($candidates === []) {
            return [];
        }

        $columns = array_map(fn (string $key): string => $qualify ? $query->qualifyColumn($key) : $key, $this->keys);
        $primaryKey = $qualify ? $query->getModel()->getQualifiedKeyName() : $query->getModel()->getKeyName();
        $found = [];

        foreach (array_chunk($candidates, StatementLimits::rowsPerStatement($this->model->getConnection(), count($this->keys))) as $slice) {
            $lookup = (clone $query)->where(function (Builder $query) use ($slice, $columns): void {
                foreach ($slice as $candidate) {
                    $query->orWhere(array_combine($columns, array_map(fn (string $key) => $candidate['unique'][$key], $this->keys)));
                }
            });

            // select() rather than get($columns), which a query() with its own select() would ignore.
            foreach ($lookup->toBase()->select(array_values(array_unique([...$columns, $primaryKey])))->get() as $record) {
                $record = (array) $record;
                $found[$this->tuple($record)][] = $record[$this->model->getKeyName()];
            }
        }

        return $found;
    }

    /**
     * What $lookup returns, or null when the database refuses a value it looks up (a key "abc" for an integer
     * column, on Postgres). In a savepoint, so the refusal leaves the chunk's transaction usable: its rows are
     * then saved one by one, where only the row holding that value fails.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $lookup
     * @return TResult|null
     */
    public function attempt(Closure $lookup): mixed
    {
        try {
            return $this->model->getConnection()->transaction($lookup);
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * Compared case and space insensitively, as a collation may; a binary value (not UTF-8) exactly, as it is.
     */
    public static function looseTuple(array $values, array $keys): string
    {
        return serialize(array_map(static function (string $key) use ($values): string {
            $value = (string) $values[$key];

            return mb_check_encoding($value, 'UTF-8') ? mb_strtolower(trim($value)) : $value;
        }, $keys));
    }

    /**
     * @return array<int, string>
     */
    public static function normalized(array $columns): array
    {
        $columns = array_map(strtolower(...), $columns);
        sort($columns);

        return $columns;
    }
}
