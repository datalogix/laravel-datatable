<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\Columns\EditableColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Events\DataTableCellUpdated;
use LogicException;

trait InteractsWithDataTableActions
{
    public function runDataTableAction(string $key, string $actionName, mixed $recordKey): mixed
    {
        $builder = $this->resolveDataTableBuilder($key);
        $action = $builder->findAction($actionName);

        if (! $action) {
            throw new LogicException("Data table [{$key}] has no action named [{$actionName}].");
        }

        $record = $this->resolveDataTableRecord($builder, $recordKey);

        if (! $action->isVisible($record) || ! $action->isAuthorized($record)) {
            abort(403);
        }

        return $action->invoke($this, $record);
    }

    /**
     * Saves a change made in an editable cell (ToggleColumn, SelectColumn...) of the row, found in the table's own
     * query like an action's, on a row the column lets be edited (403 otherwise). A value the column doesn't accept,
     * that fails its rules() or that authorize() refuses is put back in the browser, with the reason under the cell.
     *
     * @return bool Whether the value was saved.
     */
    public function updateDataTableCell(string $key, string $columnName, mixed $recordKey, mixed $value): bool
    {
        $builder = $this->resolveDataTableBuilder($key);
        $column = collect($builder->getColumns())->first(fn ($column): bool => $column->getName() === $columnName);

        if (! $column instanceof EditableColumn) {
            throw new LogicException("Data table [{$key}] has no editable column named [{$columnName}].");
        }

        $record = $this->resolveDataTableRecord($builder, $recordKey);

        if (! $column->isEditable($record)) {
            abort(403);
        }

        $cell = (string) $column->getCellKey($record);
        $this->resetErrorBag($cell);

        $accepted = $column->acceptedValue($value);
        $error = match (true) {
            $accepted === null => __('This value is not accepted.'),
            default => $column->getValidationError($accepted),
        };

        if ($error === null && ! $column->isAuthorized($record, $accepted)) {
            $error = __('You may not make this change.');
        }

        if ($error !== null) {
            $this->addError($cell, $error);
            $this->dispatch('datatable-cell-refused', cell: $cell);

            return false;
        }

        $previous = $column->value($record);
        $column->update($record, $accepted);

        DataTableCellUpdated::dispatchSafely($builder->key, $column->getName(), $record, $accepted, $previous, $this->getName());

        return true;
    }

    /**
     * The row a call from the browser names, in the table's own query: gone since the page was rendered (deleted by
     * someone else, say), or out of the table's scope, it is a not found rather than an error to report.
     */
    protected function resolveDataTableRecord(DataTableBuilder $builder, mixed $recordKey): mixed
    {
        // The key comes straight from the client: only a plain one can name a row (an array would reach whereKey()
        // as a list of them).
        $record = (is_int($recordKey) || is_string($recordKey)) && $recordKey !== ''
            ? $builder->resolveRecord($recordKey)
            : null;

        if (! $record) {
            abort(404);
        }

        return $record;
    }
}
