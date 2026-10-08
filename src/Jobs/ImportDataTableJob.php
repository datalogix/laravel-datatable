<?php

namespace Datalogix\DataTable\Jobs;

use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Exceptions\DataTableJobCancelledException;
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
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use League\Csv\Exception as CsvException;
use Livewire\Livewire;
use LogicException;
use OpenSpout\Common\Exception\OpenSpoutException;
use Throwable;

class ImportDataTableJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Localizable;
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
        public readonly ?string $locale = null,
    ) {
        $this->onConnection(config('datatable.import.queue.connection'));
        $this->onQueue(config('datatable.import.queue.name'));
        $this->timeout = (int) config('datatable.import.queue.timeout', 900);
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
        $config = $builder->importConfiguration();

        if (! $config) {
            throw new LogicException("Data table [{$this->dataTableKey}] is not importable.");
        }

        if (! $config->authorized($builder)) {
            throw new DataTableJobException("Data table [{$this->dataTableKey}] import is no longer authorized.", 'You are no longer allowed to import this table.');
        }

        // Started: the status lives for another ttl from now (start() already ran when it was queued). An atomic()
        // import says nothing more until its transaction ends, so it says now how long that may take. Cancelled
        // while it waited in the queue, it writes nothing: only the upload is left to remove.
        if (! DataTableStatusStore::update('import', $this->importId, ['processed' => 0], aliveFor: $config->isAtomic() ? $this->timeout : null)) {
            Storage::disk($this->disk)->delete($this->path);

            return;
        }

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
        $result = null;

        try {
            $reader = ImportReaderFactory::make($this->format, $localSourcePath);

            try {
                $header = $reader->header();
            } catch (CsvException|OpenSpoutException $exception) {
                throw $this->unreadableFile($exception);
            }

            $errorWriter = new ImportErrorReportWriter($localErrorPath, $header);

            $result = $this->readingRows(fn (): ImportResult => app(DataTableImporter::class)->run(
                builder: $builder,
                config: $config,
                reader: $reader,
                mapping: $mapping,
                onChunkProcessed: function (ImportResult $partial) use ($config): void {
                    // An atomic() import runs in one transaction: a status written (and locked) from inside it, in a
                    // cache kept in the same database, would stay uncommitted, and hold up a cancel from the page.
                    // It only looks for a cancel, and shows its counts once it is done.
                    if ($config->isAtomic()) {
                        if (DataTableStatusStore::isCancelled('import', $this->importId)) {
                            throw new DataTableJobCancelledException("Data table [{$this->dataTableKey}] import was cancelled.");
                        }

                        return;
                    }

                    // Rows already saved stay saved.
                    $updated = DataTableStatusStore::update('import', $this->importId, [
                        'processed' => $partial->processed,
                        'created' => $partial->created,
                        'updated' => $partial->updated,
                        'errorCount' => $partial->errorCount,
                    ]);

                    if (! $updated) {
                        throw new DataTableJobCancelledException("Data table [{$this->dataTableKey}] import was cancelled.");
                    }
                },
                onRowError: fn (ImportRowError $error) => $errorWriter->writeError($error),
            ));

            $errorWriter->close();

            if ($result->hasErrors() && ! $isLocalDisk) {
                LocalPath::persist($storage, $this->disk, $errorReportPath, $localErrorPath);
            }
        } catch (DataTableJobCancelledException) {
            $result = null;
        } finally {
            // Closed on every way out (a stream left open would stay open in a long-lived worker), and a report
            // the import never finished is no report: removed rather than left for the prune.
            $errorWriter?->close();

            if ($result === null && $isLocalDisk) {
                $storage->delete($errorReportPath);
            }

            if (! $isLocalDisk) {
                LocalPath::releaseTemporaryFile($localSourcePath);
                LocalPath::releaseTemporaryFile($localErrorPath);
            }

            $storage->delete($this->path);
        }

        if ($result === null) {
            return;
        }

        $errorReportPath = $result->hasErrors() ? $errorReportPath : null;

        $finished = DataTableStatusStore::finish('import', $this->importId, [
            'processed' => $result->processed,
            'created' => $result->created,
            'updated' => $result->updated,
            'errorCount' => $result->errorCount,
            'rolledBack' => $result->rolledBack,
            'errorReportPath' => $errorReportPath,
            'errorReportDisk' => $errorReportPath ? $this->disk : null,
        ]);

        // Cancelled after its last chunk: the rows are in, but nobody will ask for the report.
        if (! $finished) {
            if ($errorReportPath !== null) {
                $storage->delete($errorReportPath);
            }

            return;
        }

        DataTableImportFinished::dispatchSafely($this->importId, $this->dataTableKey, $result, $errorReportPath, $errorReportPath ? $this->disk : null);
    }

    /**
     * Runs the import, a row the reader can't make sense of (a broken CSV quote, a corrupt XLSX sheet) failing
     * it with the same message as a file whose header can't be read.
     *
     * @param  \Closure(): ImportResult  $import
     */
    protected function readingRows(\Closure $import): ImportResult
    {
        try {
            return $import();
        } catch (CsvException|OpenSpoutException $exception) {
            throw $this->unreadableFile($exception);
        }
    }

    protected function unreadableFile(Throwable $exception): DataTableJobException
    {
        return new DataTableJobException(
            "The uploaded file could not be read as a valid [{$this->format}] file.",
            'The file could not be read as a valid :format file.',
            ['format' => strtoupper($this->format)],
            $exception,
        );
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
            if (DataTableStatusStore::looksAbandoned('import', $this->importId, $this->connection, $this->timeout)) {
                DataTableStatusStore::fail('import', $this->importId);
            }

            return;
        }

        DataTableStatusStore::fail('import', $this->importId, $exception instanceof DataTableJobException ? $exception->userMessage() : null);

        Storage::disk($this->disk)->delete([$this->path, 'datatable-imports/'.$this->importId.'-errors.csv']);
    }
}
