<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use LogicException;

trait InteractsWithDataTableActions
{
    public function runDataTableAction(string $key, string $actionName, mixed $recordKey): mixed
    {
        $builder = $this->resolveDataTableBuilder($key);
        $action = $builder->findAction($actionName);

        if (! $action) {
            throw new LogicException("Data table action [{$actionName}] is not defined for table.");
        }

        // The key comes straight from the client: only a plain one can name a row (an array would reach whereKey()
        // as a list of them).
        $record = (is_int($recordKey) || is_string($recordKey)) && $recordKey !== ''
            ? $builder->resolveRecord($recordKey)
            : null;

        // Gone since the page was rendered (deleted by someone else, say), or left the table's scope:
        // a not found, like the 403 below, rather than an error to report.
        if (! $record) {
            abort(404);
        }

        if (! $action->isVisible($record) || ! $action->isAuthorized($record)) {
            abort(403);
        }

        return $action->invoke($this, $record);
    }
}
