<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\TrashedFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;

trait InteractsWithRecords
{
    protected ?string $recordKeyName = null;

    protected ?int $maxSelection = null;

    /**
     * How many records a bulk action or a selected-rows export takes at once (null for no limit).
     */
    public function maxSelection(?int $maxSelection): static
    {
        $this->maxSelection = $maxSelection === null ? null : max(1, $maxSelection);

        return $this;
    }

    public function getMaxSelection(): ?int
    {
        return $this->maxSelection;
    }

    public function recordKeyName(string $keyName): static
    {
        $this->recordKeyName = $keyName;

        return $this;
    }

    /**
     * A key name with its table ("posts.uuid") is read from the row by its attribute ("uuid").
     */
    public function recordKey(mixed $row): mixed
    {
        if ($row instanceof Model && $this->recordKeyName === null) {
            return $row->getKey();
        }

        $attribute = Str::afterLast($this->recordKeyName ?? 'id', '.');

        return $row instanceof Model ? $row->getAttribute($attribute) : data_get($row, $attribute);
    }

    /**
     * The query a row or a selection is found in: the table's own, with the soft-deleted rows when a TrashedFilter can
     * list them, whatever it is set to. An action can then run on (restore) a row the table shows.
     */
    protected function recordsQuery(): Builder
    {
        $query = $this->getQuery();

        foreach ($this->getAllFilters() as $filter) {
            if ($filter instanceof TrashedFilter) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }
        }

        return $query;
    }

    /**
     * The record a row action runs on, with the relations the columns read: a visible() or authorize() closure
     * that reads one on render works the same here, even with Model::preventLazyLoading().
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function resolveRecord(mixed $recordKey): mixed
    {
        $query = $this->withColumnRelations($this->recordsQuery());

        if ($this->recordKeyName !== null) {
            return $query->where($this->recordKeyColumn($query), $recordKey)->first();
        }

        return $query->whereKey($recordKey)->first();
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function resolveSelectedRecords(array $recordKeys): Collection
    {
        $recordKeys = $this->normalizeRecordKeys($recordKeys);

        if ($recordKeys === []) {
            return collect();
        }

        $query = $this->withColumnRelations($this->recordsQuery());

        return $query->whereIn($this->recordKeyColumn($query), $recordKeys)->get();
    }

    /**
     * Every record the table lists with $state, across all its pages: a bulk action's "select all". Refused
     * past maxSelection() like a selection of keys is, rather than acting on part of them. Without a limit
     * they may be any number: a LazyCollection then reads them a chunk at a time, by key rather than in
     * the table's order, each time it is gone through.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function matchingRecords(DataTableState $state): Collection|LazyCollection
    {
        $query = $this->apply($state);

        if ($this->maxSelection === null) {
            $column = $this->recordKeyColumn($query);

            return $query->reorder()->lazyById(1000, $column, Str::afterLast($column, '.'));
        }

        if ($query->toBase()->getCountForPagination() > $this->maxSelection) {
            $this->refuseSelectionOverLimit();
        }

        return $query->get();
    }

    /**
     * Whether any of the keys matches a record, without loading them.
     */
    public function hasSelectedRecords(array $recordKeys): bool
    {
        $recordKeys = $this->normalizeRecordKeys($recordKeys);

        if ($recordKeys === []) {
            return false;
        }

        $query = $this->recordsQuery();

        return $query->whereIn($this->recordKeyColumn($query), $recordKeys)->exists();
    }

    /**
     * The selected records, with the relations the columns read and in the order the table sorts them
     * by in $state: an export of the selection comes out the way it is seen on screen.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function selectedRecordsQuery(array $recordKeys, DataTableState $state): Builder
    {
        $query = $this->withColumnRelations($this->recordsQuery());

        $query->whereIn($this->recordKeyColumn($query), $this->normalizeRecordKeys($recordKeys));

        $this->applySort($query, $state);

        return $query;
    }

    /**
     * The record key with its table ("posts.id"): a table built on a join has an "id" in more than one table.
     * A key name that already has a table is kept as it is.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function recordKeyColumn(Builder $query): string
    {
        return $query->qualifyColumn($this->recordKeyName ?? $query->getModel()->getKeyName());
    }

    /**
     * The keys come straight from the client: anything that isn't a plain key is dropped, and more than
     * maxSelection() of them is refused rather than trimmed, so an action never runs on a partial selection.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function normalizeRecordKeys(array $recordKeys): array
    {
        $recordKeys = array_values(array_unique(array_filter(
            $recordKeys,
            static fn (mixed $key): bool => (is_int($key) || is_string($key)) && $key !== '',
        )));

        if ($this->maxSelection !== null && count($recordKeys) > $this->maxSelection) {
            $this->refuseSelectionOverLimit();
        }

        return $recordKeys;
    }

    protected function refuseSelectionOverLimit(): never
    {
        abort(422, __('You can select at most :max records at once.', ['max' => $this->maxSelection]));
    }
}
