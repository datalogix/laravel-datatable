<?php

namespace Datalogix\DataTable\Import;

use Datalogix\DataTable\Exceptions\ImportRowRejectedException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * The errors of the rows an import couldn't save, for the report the user downloads, and the log entry for the
 * first unexpected one of the import.
 */
class SaveErrors
{
    /**
     * Whether a save failure was reported already: one is enough to look into, a file with thousands of rows
     * failing the same way would otherwise send thousands of reports.
     */
    protected bool $reported = false;

    /**
     * A database error says no more than that: its message holds the SQL, table and column names and other rows'
     * values, which are not the user's to read (the log has it all). Any other exception (thrown by fillUsing(),
     * a model event...) is meant to explain itself.
     */
    public function make(int|string $line, array $rawRow, Throwable $exception): ImportRowError
    {
        if (! $exception instanceof ImportRowRejectedException && ! $this->reported) {
            $this->reported = true;

            report($exception);
        }

        return new ImportRowError($line, $rawRow, [
            $exception instanceof QueryException
                ? __('This row could not be saved: the database refused it.')
                : __('This row could not be saved: :reason', ['reason' => $exception->getMessage()]),
        ]);
    }
}
