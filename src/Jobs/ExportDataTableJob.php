<?php

namespace Datalogix\DataTable\Jobs;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\DataTableBuilderResolver;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use LogicException;
use Throwable;

class ExportDataTableJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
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
    ) {
        $this->onConnection(config('datatable.export.queue.connection'));
        $this->onQueue(config('datatable.export.queue.name'));
        $this->timeout = (int) config('datatable.export.queue.timeout', 600);
    }

    /**
     * Runs as the user who started it (see AuthContext), so authorize() and a user-scoped query()
     * see the same user here as they did in the request.
     */
    public function handle(): void
    {
        AuthContext::actingAs($this->auth, fn () => $this->process());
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

        $disk = config('datatable.export.disk', 'local');
        $storage = Storage::disk($disk);
        $isLocalDisk = LocalPath::isLocalDisk($disk);
        $filename = Str::slug($builder->name ?: $builder->key).'-'.now()->format('Y-m-d-His').'.'.$this->format;
        $path = 'datatable-exports/'.$this->exportId.'.'.$this->format;
        $localPath = $isLocalDisk ? $storage->path($path) : tempnam(sys_get_temp_dir(), 'datatable-export-');

        if (! $isLocalDisk) {
            LocalPath::registerTemporaryFileCleanup($localPath);
        }

        try {
            $writer = ExportWriterFactory::make($this->format, $localPath, $this->delimiter);

            app(DataTableExporter::class)->run(
                builder: $builder,
                config: $config,
                writer: $writer,
                state: $this->state ? DataTableState::fromArray($this->state) : null,
                recordKeys: $this->recordKeys,
                columns: $this->columns,
            );

            LocalPath::persist($storage, $disk, $path, $localPath);
        } finally {
            if (! $isLocalDisk) {
                @unlink($localPath);
            }
        }

        DataTableStatusStore::finish('export', $this->exportId, [
            'disk' => $disk,
            'path' => $path,
            'filename' => $filename,
        ]);

        event(new DataTableExportFinished($this->exportId, $this->dataTableKey, $disk, $path));
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        DataTableStatusStore::fail('export', $this->exportId, $exception instanceof DataTableJobException ? $exception->userMessage() : null);

        $disk = config('datatable.export.disk', 'local');
        $path = 'datatable-exports/'.$this->exportId.'.'.$this->format;

        Storage::disk($disk)->delete($path);
    }
}
