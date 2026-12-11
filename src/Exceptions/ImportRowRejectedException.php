<?php

namespace Datalogix\DataTable\Exceptions;

use LogicException;

/**
 * A row the import refuses on purpose (its key matches a record outside of the table...): an expected outcome
 * that goes to the error report, not to the log.
 */
class ImportRowRejectedException extends LogicException
{
    /**
     * @param  array<int, string>  $keys
     */
    public static function existsOutsideTable(array $keys): self
    {
        return new self(__('A record with the same [:keys] already exists outside of this data table, so it was not overwritten.', ['keys' => implode(', ', $keys)]));
    }

    public static function notListed(string $key, mixed $value): self
    {
        return new self(__('No record with [:key] :value is listed in this table.', ['key' => $key, 'value' => $value]));
    }
}
