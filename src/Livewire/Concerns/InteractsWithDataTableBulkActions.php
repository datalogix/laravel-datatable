<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Support\Enumerable;
use LogicException;

trait InteractsWithDataTableBulkActions
{
    /**
     * The selection the bulk bar sets (deferred) before calling runDataTableBulkAction()/resolveDataTableBulkConfirmMessage() without
     * it: the call is then left with the table and action names, the arguments a wire:target can match.
     *
     * @var array<int, int|string>
     */
    public array $dataTableBulkRecordKeys = [];

    public bool $dataTableBulkAllMatching = false;

    /**
     * @param  array<int, int|string>|null  $recordKeys  The selected keys; null for the ones in $dataTableBulkRecordKeys.
     * @param  bool|null  $allMatching  Every record the table lists with its current search, filters and sort, across all pages,
     *                                  instead of the selected keys (the "select all" of the bulk bar); null for $dataTableBulkAllMatching.
     */
    public function runDataTableBulkAction(string $key, string $actionName, ?array $recordKeys = null, ?bool $allMatching = null): mixed
    {
        $recordKeys ??= $this->dataTableBulkRecordKeys;
        $allMatching ??= $this->dataTableBulkAllMatching;
        $this->forgetDataTableBulkSelection();

        [$builder, $bulkAction] = $this->resolveVisibleDataTableBulkAction($key, $actionName);

        $records = $this->resolveBulkActionRecords($builder, $recordKeys, $allMatching);

        if (! $bulkAction->isAuthorized($records)) {
            abort(403);
        }

        return $bulkAction->invoke($this, $records);
    }

    public function resolveDataTableBulkConfirmMessage(string $key, string $actionName, ?array $recordKeys = null, ?bool $allMatching = null): ?string
    {
        $recordKeys ??= $this->dataTableBulkRecordKeys;
        $allMatching ??= $this->dataTableBulkAllMatching;
        $this->forgetDataTableBulkSelection();

        [$builder, $bulkAction] = $this->resolveVisibleDataTableBulkAction($key, $actionName);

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

    /**
     * @return array{DataTableBuilder, BulkAction}
     */
    protected function resolveVisibleDataTableBulkAction(string $key, string $actionName): array
    {
        $builder = $this->resolveDataTableBuilder($key);
        $bulkAction = $builder->findBulkAction($actionName)
            ?? throw new LogicException("Data table [{$key}] has no bulk action named [{$actionName}].");

        // Hidden from the bulk bar means not runnable either, like a row action.
        if (! $bulkAction->isVisible()) {
            abort(403);
        }

        return [$builder, $bulkAction];
    }

    /**
     * The bar sets the selection again before each call: kept, it would only ride along in every later request.
     */
    protected function forgetDataTableBulkSelection(): void
    {
        $this->dataTableBulkRecordKeys = [];
        $this->dataTableBulkAllMatching = false;
    }

    /**
     * A Collection, or a LazyCollection for "select all" on a table without a selection limit.
     */
    protected function resolveBulkActionRecords(DataTableBuilder $builder, array $recordKeys, bool $allMatching): Enumerable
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
