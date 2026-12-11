<?php

namespace Datalogix\DataTable\Events;

/**
 * An editable cell (ToggleColumn, SelectColumn, InputColumn...) saved a new value on its row: for an audit trail
 * or a notification, without an updateUsing() of your own. A listener that throws is reported; the value stays saved.
 *
 * @phpstan-consistent-constructor
 */
class DataTableCellUpdated
{
    use DispatchesSafely;

    /**
     * @param  mixed  $record  The row, as the table's query found it (a model, usually), after the save.
     * @param  mixed  $previousValue  The column's value on the row before the change.
     */
    public function __construct(
        public readonly string $dataTableKey,
        public readonly string $column,
        public readonly mixed $record,
        public readonly mixed $value,
        public readonly mixed $previousValue,
        public readonly ?string $componentName = null,
    ) {}
}
