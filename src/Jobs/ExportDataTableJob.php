<?php

namespace Datalogix\DataTable\Jobs;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobCancelledException;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Export\ExportFile;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Livewire\Livewire;
use LogicException;
use Throwable;

class ExportDataTableJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Localizable;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly string $componentName,
        public readonly string $dataTableKey,
        public readonly array $mountState,
        public readonly string $format,
        public readonly ?array $state,
        public readonly ?array $recordKeys,
        public readonly ?array $columns,
        public readonly string $exportId,
        public readonly ?array $auth = null,
        public readonly ?string $delimiter = null,
        public readonly ?string $locale = null,
    ) {
        $this->onConnection(config('datatable.export.queue.connection'));
        $this->onQueue(config('datatable.export.queue.name'));
        $this->timeout = (int) config('datatable.export.queue.timeout', 600);
    }

    /**
     * Runs as the user who started it (see AuthContext), so authorize() and a user-scoped query()
     * see the same user here as they did in the request, and in their locale: labels, messages and the
     * CSV separator come out the way they would have in the request.
     */
    public function handle(): void
    {
        $this->withLocale($this->locale, fn () => AuthContext::actingAs($this->auth, fn () => $this->process()));
    }

    protected function process(): void
    {
        $component = Livewire::new($this->componentName);

        MountStateSnapshot::replay($component, $this->mountState);

        $builder = DataTableBuilderResolver::resolve($component, $this->dataTableKey);
        $config = $builder->exportConfiguration();

        if (! $config) {
            throw new LogicException("Data table [{$this->dataTableKey}] is not exportable.");
        }

        if (! $config->authorized($builder)) {
            throw new DataTableJobException("Data table [{$this->dataTableKey}] export is no longer authorized.", 'You are no longer allowed to export this table.');
        }

        // Started: the status lives for another ttl from now, not from when the job was queued. Cancelled while it
        // waited in the queue, it writes nothing, and there is nothing to do.
        if (! DataTableStatusStore::update('export', $this->exportId, ['processed' => 0])) {
            return;
        }

        try {
            $file = ExportFile::write(
                builder: $builder,
                config: $config,
                exportId: $this->exportId,
                format: $this->format,
                state: $this->state ? DataTableState::fromArray($this->state) : null,
                recordKeys: $this->recordKeys,
                columns: $this->columns,
                delimiter: $this->delimiter,
                onChunkWritten: function (int $written): void {
                    if (! DataTableStatusStore::update('export', $this->exportId, ['processed' => $written])) {
                        throw new DataTableJobCancelledException("Data table [{$this->dataTableKey}] export was cancelled.");
                    }
                },
            );
        } catch (DataTableJobCancelledException) {
            return;
        }

        $finished = DataTableStatusStore::finish('export', $this->exportId, $file);

        // Cancelled after its last chunk: nobody will ask for the file.
        if (! $finished) {
            Storage::disk($file['disk'])->delete($file['path']);

            return;
        }

        DataTableExportFinished::dispatchSafely($this->exportId, $this->dataTableKey, $file['disk'], $file['path']);
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        // Delivered again after retry_after: either the first run still works (its timeout is longer), and owns
        // the status and the files, or its worker died (killed, out of memory) and nobody will finish it. With
        // retry_after above the timeout, the first run is over by then; otherwise one silent (it says it is alive
        // after every chunk) for longer than retry_after is taken for dead. The job then fails, its files left to
        // datatable:prune-files in case it still writes them. A timeout is a MaxAttemptsExceededException too,
        // but there the run itself is over: it fails like any other.
        if ($exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException) {
            if (DataTableStatusStore::looksAbandoned('export', $this->exportId, $this->connection, $this->timeout)) {
                DataTableStatusStore::fail('export', $this->exportId);
            }

            return;
        }

        DataTableStatusStore::fail('export', $this->exportId, $exception instanceof DataTableJobException ? $exception->userMessage() : null);

        $disk = config('datatable.export.disk', 'local');
        $path = 'datatable-exports/'.$this->exportId.'.'.$this->format;

        Storage::disk($disk)->delete($path);
    }
}
