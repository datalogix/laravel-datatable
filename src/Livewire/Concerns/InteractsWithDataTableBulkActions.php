<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Support\Collection;
use LogicException;

trait InteractsWithDataTableBulkActions
{
    /**
     * @param  bool  $allMatching  Every record the table lists with its current search, filters and sort, across all pages,
     *                             instead of the selected keys (the "select all" of the bulk bar).
     */
    public function runBulkAction(string $key, string $actionName, array $recordKeys, bool $allMatching = false): mixed
    {
        $builder = $this->resolveDataTableBuilder($key);
        $bulkAction = $builder->findBulkAction($actionName);

        if (! $bulkAction) {
            throw new LogicException("Data table bulk action [{$actionName}] is not defined for table.");
        }

        $records = $this->resolveBulkActionRecords($builder, $recordKeys, $allMatching);

        if (! $bulkAction->isAuthorized($records)) {
            abort(403);
        }

        return $bulkAction->invoke($this, $records);
    }

    public function getBulkActionConfirmMessage(string $key, string $actionName, array $recordKeys, bool $allMatching = false): ?string
    {
        $builder = $this->resolveDataTableBuilder($key);
        $bulkAction = $builder->findBulkAction($actionName);

        if (! $bulkAction) {
            throw new LogicException("Data table bulk action [{$actionName}] is not defined for table.");
        }

        if (! $bulkAction->needsRecordsToConfirm()) {
            if (! $allMatching && ! $builder->hasSelectedRecords($recordKeys)) {
                abort(404);
            }

            return $bulkAction->getConfirmMessage(collect());
        }

        $records = $this->resolveBulkActionRecords($builder, $recordKeys, $allMatching);

        if (! $bulkAction->isAuthorized($records)) {
            abort(403);
        }

        return $bulkAction->getConfirmMessage($records);
    }

    protected function resolveBulkActionRecords(DataTableBuilder $builder, array $recordKeys, bool $allMatching): Collection
    {
        $records = $allMatching
            ? $builder->matchingRecords($this->resolveDataTableState($builder))
            : $builder->resolveSelectedRecords($recordKeys);

        // None of them is there any more (deleted since the page was rendered, say), or none was sent.
        if ($records->isEmpty()) {
            abort(404);
        }

        return $records;
    }
}
