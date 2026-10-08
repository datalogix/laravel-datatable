<?php

namespace Datalogix\DataTable\Jobs;

use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobException;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\DataTableImporter;
use Datalogix\DataTable\Import\ImportErrorReportWriter;
use Datalogix\DataTable\Import\ImportResult;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Import\Readers\ImportReaderFactory;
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
use League\Csv\Exception as CsvException;
use Livewire\Livewire;
use LogicException;
use OpenSpout\Common\Exception\OpenSpoutException;
use Throwable;

class ImportDataTableJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly string $componentName,
        public readonly string $dataTableKey,
        public readonly array $mountState,
        public readonly string $disk,
        public readonly string $path,
        public readonly string $format,
        public readonly array $columnMapping,
        public readonly string $importId,
        public readonly ?array $auth = null,
    ) {
        $this->onConnection(config('datatable.import.queue.connection'));
        $this->onQueue(config('datatable.import.queue.name'));
        $this->timeout = (int) config('datatable.import.queue.timeout', 900);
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
        $config = $builder->importConfiguration();

        if (! $config) {
            throw new LogicException("Data table [{$this->dataTableKey}] is not importable.");
        }

        if (! $config->authorized($builder)) {
            throw new DataTableJobException("Data table [{$this->dataTableKey}] import is no longer authorized.", 'You are no longer allowed to import this table.');
        }

        DataTableStatusStore::start('import', $this->importId);

        $storage = Storage::disk($this->disk);
        $isLocalDisk = LocalPath::isLocalDisk($this->disk);
        $localSourcePath = LocalPath::materialize($storage, $this->disk, $this->path);

        $mapping = new ColumnMapping($this->columnMapping, array_keys($config->fields()));
        $errorReportPath = 'datatable-imports/'.$this->importId.'-errors.csv';
        $localErrorPath = $isLocalDisk ? $storage->path($errorReportPath) : tempnam(sys_get_temp_dir(), 'datatable-import-errors-');

        if (! $isLocalDisk) {
            LocalPath::registerTemporaryFileCleanup($localErrorPath);
        }

        $errorWriter = null;

        try {
            $reader = ImportReaderFactory::make($this->format, $localSourcePath);

            try {
                $header = $reader->header();
            } catch (CsvException|OpenSpoutException $exception) {
                throw new DataTableJobException(
                    "The uploaded file could not be read as a valid [{$this->format}] file.",
                    'The file could not be read as a valid :format file.',
                    ['format' => strtoupper($this->format)],
                    $exception,
                );
            }

            $errorWriter = new ImportErrorReportWriter($localErrorPath, $header);

            $result = app(DataTableImporter::class)->run(
                builder: $builder,
                config: $config,
                reader: $reader,
                mapping: $mapping,
                onChunkProcessed: fn (ImportResult $partial) => DataTableStatusStore::update('import', $this->importId, [
                    'processed' => $partial->processed,
                    'created' => $partial->created,
                    'updated' => $partial->updated,
                    'errorCount' => $partial->errorCount,
                ]),
                onRowError: fn (ImportRowError $error) => $errorWriter->writeError($error),
            );

            $errorWriter->close();

            if ($result->hasErrors() && ! $isLocalDisk) {
                LocalPath::persist($storage, $this->disk, $errorReportPath, $localErrorPath);
            }
        } finally {
            if (! $isLocalDisk) {
                @unlink($localSourcePath);
                @unlink($localErrorPath);
            }

            $storage->delete($this->path);
        }

        $errorReportPath = $result->hasErrors() ? $errorReportPath : null;

        DataTableStatusStore::finish('import', $this->importId, [
            'processed' => $result->processed,
            'created' => $result->created,
            'updated' => $result->updated,
            'errorCount' => $result->errorCount,
            'rolledBack' => $result->rolledBack,
            'errorReportPath' => $errorReportPath,
            'errorReportDisk' => $errorReportPath ? $this->disk : null,
        ]);

        event(new DataTableImportFinished($this->importId, $this->dataTableKey, $result, $errorReportPath));
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        DataTableStatusStore::fail('import', $this->importId, $exception instanceof DataTableJobException ? $exception->userMessage() : null);

        Storage::disk($this->disk)->delete($this->path);
    }
}
