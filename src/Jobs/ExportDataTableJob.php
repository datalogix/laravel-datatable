<?php

namespace Datalogix\DataTable\Jobs;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobCancelledException;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportFile;
use Datalogix\DataTable\Jobs\Concerns\HandlesDataTableJobFailure;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Datalogix\DataTable\Support\QueueSetup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Livewire\Livewire;
use LogicException;

class ExportDataTableJob implements ShouldQueue
{
    use Dispatchable;
    use HandlesDataTableJobFailure;
    use InteractsWithQueue;
    use Localizable;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = QueueSetup::DEFAULT_TIMEOUTS['export'];

    public function __construct(
        public readonly string $componentName,
        public readonly string $dataTableKey,
        public readonly array $mountState,
        public readonly string $format,
        public readonly ?array $state,
        public readonly ?array $columns,
        public readonly string $exportId,
        public readonly ?array $auth = null,
        public readonly ?string $delimiter = null,
        public readonly ?string $locale = null,
    ) {
        $this->onConnection(config('datatable.export.queue.connection'));
        $this->onQueue(config('datatable.export.queue.name'));
        $this->timeout = QueueSetup::timeout('export');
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
        $config = $builder->getExportConfiguration();

        if (! $config instanceof ExportConfiguration) {
            throw new LogicException("Data table [{$this->dataTableKey}] is not exportable.");
        }

        if (! $config->isAuthorized($builder)) {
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
                recordKeys: null,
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

        DataTableExportFinished::dispatchSafely(
            exportId: $this->exportId,
            dataTableKey: $this->dataTableKey,
            disk: $file['disk'],
            path: $file['path'],
            filename: $file['filename'],
            componentName: $this->componentName,
            startedBy: $this->auth,
        );
    }

    protected function transferType(): string
    {
        return 'export';
    }

    protected function transferId(): string
    {
        return $this->exportId;
    }

    protected function deleteJobFiles(): void
    {
        Storage::disk(ExportFile::disk())->delete(ExportFile::path($this->exportId, $this->format));
    }
}
