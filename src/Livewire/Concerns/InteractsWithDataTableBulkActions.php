<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use LogicException;

trait InteractsWithDataTableBulkActions
{
    public function runBulkAction(string $key, string $actionName, array $recordKeys): mixed
    {
        $builder = $this->resolveDataTableBuilder($key);
        $bulkAction = $builder->findBulkAction($actionName);

        if (! $bulkAction) {
            throw new LogicException("Data table bulk action [{$actionName}] is not defined for table.");
        }

        $records = $builder->resolveSelectedRecords($recordKeys);

        if ($records->isEmpty()) {
            throw new LogicException('No records are selected for this data table.');
        }

        return $bulkAction->invoke($this, $records);
    }

    public function getBulkActionConfirmMessage(string $key, string $actionName, array $recordKeys): ?string
    {
        $builder = $this->resolveDataTableBuilder($key);
        $bulkAction = $builder->findBulkAction($actionName);

        if (! $bulkAction) {
            throw new LogicException("Data table bulk action [{$actionName}] is not defined for table.");
        }

        $records = $builder->resolveSelectedRecords($recordKeys);

        if ($records->isEmpty()) {
            throw new LogicException('No records are selected for this data table.');
        }

        return $bulkAction->getConfirmMessage($records);
    }
}
