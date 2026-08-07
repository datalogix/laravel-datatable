<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use LogicException;

trait InteractsWithDataTableActions
{
    public function runAction(string $key, string $actionName, mixed $recordKey): mixed
    {
        $builder = $this->resolveDataTableBuilder($key);
        $action = $builder->findAction($actionName);

        if (! $action) {
            throw new LogicException("Data table action [{$actionName}] is not defined for table.");
        }

        $record = $builder->resolveRecord($recordKey);

        if (! $record) {
            throw new LogicException("Data table record [{$recordKey}] was not found for table.");
        }

        if (! $action->isVisible($record)) {
            abort(403);
        }

        return $action->invoke($this, $record);
    }
}
