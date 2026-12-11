<?php

namespace Datalogix\DataTable\Import\Writers;

/**
 * What a fast upsert writes for a row without saving a model: what the model would save.
 */
class FastAttributes
{
    public function __construct(protected UpsertKeys $keys) {}

    /**
     * Filled (only the model's fillable attributes, but all of what fillUsing() forced) and through its casts and
     * mutators, the upsert keys included. A record updated gets none of the model's default attributes: they are
     * no value of the file's.
     */
    public function for(array $row, array $forced, bool $forInsert): array
    {
        $record = $this->keys->model->newInstance();

        if (! $forInsert) {
            $record->setRawAttributes([]);
        }

        $record->fill(array_diff_key($row, $forced))->forceFill($forced);

        return [...$record->getAttributes(), ...$this->keys->stored($row, $forced)];
    }

    /**
     * The unique ids (HasUuids, HasUlids) and timestamps a model sets on create, for a row inserted without it.
     */
    public function withInsertDefaults(array $row): array
    {
        $model = $this->keys->model;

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
}
