<?php

namespace Datalogix\DataTable\Jobs\Concerns;

use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

trait HandlesDataTableJobFailure
{
    /**
     * The job's type in DataTableStatusStore: "export" or "import".
     */
    abstract protected function transferType(): string;

    abstract protected function transferId(): string;

    /**
     * Removes what the job wrote or was handed (a partial export, an upload, an error report).
     */
    abstract protected function deleteJobFiles(): void;

    public function failed(Throwable $exception): void
    {
        report($exception);

        $type = $this->transferType();
        $id = $this->transferId();

        // Finished before the worker gave up on it (a slow listener of the finished event ran into the timeout).
        if ((DataTableStatusStore::get($type, $id)['status'] ?? null) === 'finished') {
            return;
        }

        // Delivered again after retry_after: either the first run still works (its timeout is longer), and owns
        // the status and the files, or its worker died (killed, out of memory) and nobody will finish it. With
        // retry_after above the timeout, the first run is over by then; otherwise one silent (it says it is alive
        // after every chunk) for longer than retry_after is taken for dead. The job then fails, its files left to
        // datatable:prune-files in case it still writes them. A timeout is a MaxAttemptsExceededException too,
        // but there the run itself is over: it fails like any other.
        if ($exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException) {
            if (DataTableStatusStore::looksAbandoned($type, $id, $this->connection, $this->timeout)) {
                DataTableStatusStore::fail($type, $id);
            }

            return;
        }

        DataTableStatusStore::fail($type, $id, $exception instanceof DataTableJobException ? $exception->userMessage() : null);

        $this->deleteJobFiles();
    }
}
