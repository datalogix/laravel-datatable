<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportErrorReportWriter;
use Datalogix\DataTable\Import\ImportField;
use Datalogix\DataTable\Import\ImportFile;
use Datalogix\DataTable\Import\Readers\ImportReaderFactory;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Csv\Exception as CsvException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use LogicException;
use OpenSpout\Common\Exception\OpenSpoutException;
use Throwable;

trait InteractsWithDataTableImport
{
    use WithFileUploads;

    public $dataTableImportFile = null;

    /**
     * The table whose import modal was opened last (see openDataTableImport()): the one the file being sent
     * is for. The file input is the component's, so without it a file sent in one table's modal would be
     * ready to go in another's.
     */
    #[Locked]
    public ?string $dataTableImportUploadTable = null;

    /**
     * Read from the file on the server: the client sees them, it doesn't get to change them (a header the
     * table left out, like the primary key, put back in).
     */
    #[Locked]
    public array $dataTableImportHeader = [];

    #[Locked]
    public array $dataTableImportFields = [];

    /**
     * The field chosen for each file column, by the column's position in $dataTableImportHeader. By position,
     * not by header: the select binds to "dataTableImportMapping.<key>", and a header like "Qtd." or "Obs."
     * would turn into a nested path there. Keys that are header names are still read as such.
     *
     * @var array<int|string, mixed>
     */
    public array $dataTableImportMapping = [];

    /**
     * The import of each table, by table key: its job id and its last known status. Every table has its own, so
     * sending a file in a second table doesn't lose the first one's import (like $dataTableExportJobs).
     *
     * Server-set only: whoever holds a finished job's id can download its error report.
     *
     * @var array<string, array{id: string, status: array<string, mixed>|null}>
     */
    #[Locked]
    public array $dataTableImportJobs = [];

    /**
     * The key of the table the file being mapped belongs to: one file is mapped at a time, so with two importable
     * tables only that one's modal shows the mapping.
     */
    #[Locked]
    public ?string $dataTableImportTable = null;

    /**
     * @return array<int, string>
     */
    public function availableDataTableImportFormats(): array
    {
        return ImportReaderFactory::supportedFormats();
    }

    /**
     * @return array<string, string>
     */
    public function availableDataTableImportFormatOptions(): array
    {
        $formats = $this->availableDataTableImportFormats();

        return array_combine($formats, array_map('strtoupper', $formats));
    }

    /**
     * Called as $key's import modal opens. A file sent in another table's modal isn't this one's: it is let go,
     * along with a mapping made for another table. Imports already running stay on show in their own modals.
     */
    public function openDataTableImport(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireImportConfiguration($builder, $builder->key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        if ($this->dataTableImportUploadTable !== $builder->key) {
            $this->dataTableImportFile = null;
        }

        // An import shows as it is now, not as it was when the modal was last open.
        $this->refreshDataTableImportStatus($builder->key);

        if ($this->dataTableImportTable !== $builder->key) {
            $this->forgetDataTableImportMapping();
        }

        $this->dataTableImportUploadTable = $builder->key;
    }

    /**
     * Whether $builder's modal has a file ready to be mapped: one sent in that modal, or sent before any import
     * modal was opened.
     */
    public function hasDataTableImportFile(DataTableBuilder $builder): bool
    {
        return $this->dataTableImportFile !== null
            && ($this->dataTableImportUploadTable === null || $this->dataTableImportUploadTable === $builder->key);
    }

    /**
     * Reads the header of the file just sent in $key's modal and moves the modal on to mapping its columns to
     * the table's fields, guessed from their names.
     */
    public function prepareDataTableImport(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireImportConfiguration($builder, $builder->key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        if ($this->dataTableImportFile !== null && ! $this->hasDataTableImportFile($builder)) {
            throw new LogicException("The file was sent in data table [{$this->dataTableImportUploadTable}]'s import modal, not [{$builder->key}]'s.");
        }

        ImportErrorReportWriter::assertSupported();

        $this->validateDataTableImportFile();

        $extension = strtolower($this->dataTableImportFile->getClientOriginalExtension());

        ImportReaderFactory::assertSupported($extension);

        $reader = ImportReaderFactory::make(
            $extension,
            $this->dataTableImportFile->getRealPath(),
        );

        try {
            $header = $reader->header();
        } catch (CsvException|OpenSpoutException) {
            $header = [];
        }

        // An empty, broken or header-less file: said under the file field, not as an error page.
        if (array_filter($header, static fn (mixed $name): bool => trim((string) $name) !== '') === []) {
            throw ValidationException::withMessages([
                'dataTableImportFile' => __('The file could not be read as a valid :format file.', [
                    'format' => strtoupper($extension),
                ]),
            ]);
        }

        if (in_array('', array_map('trim', $header), true)) {
            throw ValidationException::withMessages([
                'dataTableImportFile' => __('Every column of the file needs a name in its first row.'),
            ]);
        }

        // Rows are read by header name: two columns by one name can't both be read (the job would fail on it).
        $duplicates = array_unique(array_diff_assoc($header, array_unique($header)));

        if ($duplicates !== []) {
            throw ValidationException::withMessages([
                'dataTableImportFile' => __('The file has more than one column named :name.', ['name' => implode(', ', $duplicates)]),
            ]);
        }

        $requiredFields = $config->requiredFields();

        // A new file of this table: a finished import of it makes way for the new mapping.
        unset($this->dataTableImportJobs[$builder->key]);
        $this->dataTableImportTable = $builder->key;
        $this->dataTableImportHeader = $this->filterDataTableImportHeader($header, $config);
        $this->dataTableImportFields = array_map(
            static fn (ImportField $field): array => ['name' => $field->name(), 'label' => $field->getLabel(), 'required' => isset($requiredFields[$field->name()])],
            array_values($config->fields()),
        );
        $this->dataTableImportMapping = $this->guessDataTableImportMapping($this->dataTableImportHeader, $config);

        // A field guessed for two columns is flagged under both selects right away, as when one is picked.
        $this->updatedDataTableImportMapping();
    }

    protected static function normalizeDataTableImportText(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replace(['_', '-', '.'], ' ')->squish()->replace(' ', '')->value();
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    protected function filterDataTableImportHeader(array $headers, ImportConfiguration $config): array
    {
        $primaryKey = $config->primaryKey();

        if ($primaryKey === null || $config->upsertsByPrimaryKey()) {
            return $headers;
        }

        $normalizedPrimaryKey = static::normalizeDataTableImportText($primaryKey);

        return array_values(array_filter(
            $headers,
            static fn (string $header): bool => static::normalizeDataTableImportText($header) !== $normalizedPrimaryKey,
        ));
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    protected function guessDataTableImportMapping(array $headers, ImportConfiguration $config): array
    {
        $fieldsByNormalizedName = [];

        foreach ($config->fields() as $field) {
            $fieldsByNormalizedName[static::normalizeDataTableImportText($field->name())] ??= $field->name();
            $fieldsByNormalizedName[static::normalizeDataTableImportText(__($field->name()))] ??= $field->name();
            $fieldsByNormalizedName[static::normalizeDataTableImportText($field->getLabel())] ??= $field->name();
            // As the export writes its header: translated.
            $fieldsByNormalizedName[static::normalizeDataTableImportText(__($field->getLabel()))] ??= $field->name();
        }

        $mapping = [];

        foreach ($headers as $position => $header) {
            $mapping[$position] = $fieldsByNormalizedName[static::normalizeDataTableImportText($header)] ?? '';
        }

        return $mapping;
    }

    /**
     * The mapping by header name, which is what the import reads rows by.
     *
     * @return array<string, string>
     */
    protected function dataTableImportMappingByHeader(): array
    {
        $mapping = [];

        foreach ($this->dataTableImportMapping as $key => $field) {
            $header = is_int($key) && array_key_exists($key, $this->dataTableImportHeader) ? $this->dataTableImportHeader[$key] : (string) $key;
            $mapping[$header] = is_string($field) ? $field : '';
        }

        return $mapping;
    }

    public function runDataTableImport(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireImportConfiguration($builder, $builder->key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        ImportErrorReportWriter::assertSupported();

        // Only a file prepared for this table: prepareDataTableImport() read its header (leaving out what the
        // table doesn't import, like the primary key) and the mapping is for this table's fields.
        if ($this->dataTableImportTable !== $builder->key) {
            throw new LogicException($this->dataTableImportTable === null
                ? "No file was prepared for data table [{$builder->key}]: call prepareDataTableImport() first."
                : "The file being imported was prepared for data table [{$this->dataTableImportTable}], not [{$builder->key}].");
        }

        $this->validateDataTableImportFile();

        $extension = strtolower($this->dataTableImportFile->getClientOriginalExtension());

        ImportReaderFactory::assertSupported($extension);

        $this->validateDataTableImportMapping($config);

        $sync = $config->asyncThreshold() === null
            || $this->countDataTableImportRows($extension, $config->asyncThreshold(), $config->getChunkSize()) < $config->asyncThreshold();

        $disk = ImportFile::disk();
        $importId = (string) Str::uuid();
        // Named after the import, so datatable:prune-files can tell an upload still waiting in the queue.
        $path = $this->dataTableImportFile->storeAs(ImportFile::DIRECTORY, $importId.'.'.$extension, $disk);

        DataTableStatusStore::start('import', $importId, queued: ! $sync);

        $job = new ImportDataTableJob(
            componentName: $this->getName(),
            dataTableKey: $builder->key,
            mountState: MountStateSnapshot::capture($this, $config->mountStateProperties()),
            disk: $disk,
            path: $path,
            format: $extension,
            columnMapping: $this->dataTableImportMappingByHeader(),
            importId: $importId,
            auth: AuthContext::capture(),
            locale: app()->getLocale(),
        );

        if ($sync) {
            try {
                dispatch_sync($job);
            } catch (Throwable $exception) {
                // Already reported and marked failed by the job's failed(), which the modal shows. Not so when
                // it never ran (its payload couldn't be made): rethrown rather than left processing forever.
                if ((DataTableStatusStore::get('import', $importId)['status'] ?? null) === 'processing') {
                    throw $exception;
                }
            }
        } else {
            dispatch($job);
        }

        $this->dataTableImportJobs[$builder->key] = ['id' => $importId, 'status' => null];
        $this->dataTableImportFile = null;
        $this->dataTableImportUploadTable = null;
        $this->forgetDataTableImportMapping();

        if ($sync) {
            $this->refreshDataTableImportStatus($builder->key);
        }
    }

    /**
     * How many rows the uploaded file has, counting no further than $limit: whether it is small enough to
     * import right away. A file that can't be read counts as big, so the job reports why in the background.
     */
    protected function countDataTableImportRows(string $extension, int $limit, int $chunkSize): int
    {
        $count = 0;

        try {
            foreach (ImportReaderFactory::make($extension, $this->dataTableImportFile->getRealPath())->chunks(min($limit, $chunkSize)) as $chunk) {
                $count += count($chunk);

                if ($count >= $limit) {
                    break;
                }
            }
        } catch (Throwable) {
            return $limit;
        }

        return $count;
    }

    /**
     * Reads the status of $key's import again, or of every table's when no key is given.
     */
    public function refreshDataTableImportStatus(?string $key = null): void
    {
        foreach ($key === null ? array_keys($this->dataTableImportJobs) : [$key] as $tableKey) {
            if (! isset($this->dataTableImportJobs[$tableKey])) {
                continue;
            }

            // Gone from the cache (expired, evicted, or never picked up by a worker): said, instead of polling forever.
            $this->dataTableImportJobs[$tableKey]['status'] = DataTableStatusStore::get('import', $this->dataTableImportJobs[$tableKey]['id'])
                ?? ['status' => 'failed', 'message' => ['The import is no longer being tracked. Check the table before importing the file again.', []]];
        }
    }

    /**
     * The status of $builder's import: null right after it started, until it is first read.
     *
     * @return array<string, mixed>|null
     */
    public function dataTableImportStatus(DataTableBuilder $builder): ?array
    {
        return $this->dataTableImportJobs[$builder->key]['status'] ?? null;
    }

    /**
     * Sends the browser to a short-lived signed URL that streams $key's error report once (see downloadDataTableExport()).
     */
    public function downloadDataTableImportErrors(string $key): void
    {
        $id = $this->dataTableImportJobs[$key]['id'] ?? null;

        if ($id === null) {
            throw new LogicException('No import error report is available for this data table.');
        }

        $status = DataTableStatusStore::get('import', $id);

        // The status is gone (expired), or there is no report (any more): the modal shows what there is instead.
        if ($status === null || empty($status['errorReportPath'])) {
            $this->refreshDataTableImportStatus($key);

            return;
        }

        // The file is gone (pruned): the modal says so instead of a download that fails.
        if (! Storage::disk($status['errorReportDisk'] ?? ImportFile::disk())->exists($status['errorReportPath'])) {
            $this->dataTableImportJobs[$key]['status'] = [...Arr::except($status, ['errorReportPath', 'errorReportDisk']), 'errorReportGone' => true];

            return;
        }

        // The modal drops its download button: the report is handed out once.
        $this->dataTableImportJobs[$key]['status'] = Arr::except($status, ['errorReportPath', 'errorReportDisk']);

        $this->redirect(DataTableDownloadController::url('import', $id));
    }

    /**
     * Stops $key's running import at its next chunk: what it saved stays saved, unless the import is atomic().
     * One already finished or failed is only forgotten.
     */
    public function cancelDataTableImport(string $key): void
    {
        if (($id = $this->dataTableImportJobs[$key]['id'] ?? null) !== null) {
            DataTableStatusStore::cancel('import', $id);
        }

        $this->resetDataTableImport($key);
    }

    /**
     * Forgets $key's import (the job itself goes on) and the file being mapped for it, or every table's when no
     * key is given.
     */
    public function resetDataTableImport(?string $key = null): void
    {
        if ($key === null) {
            $this->dataTableImportJobs = [];
        } else {
            unset($this->dataTableImportJobs[$key]);
        }

        if ($key === null || $this->dataTableImportTable === $key || $this->dataTableImportUploadTable === $key) {
            $this->dataTableImportFile = null;
            $this->dataTableImportUploadTable = null;
            $this->forgetDataTableImportMapping();
        }
    }

    protected function forgetDataTableImportMapping(): void
    {
        $this->dataTableImportHeader = [];
        $this->dataTableImportFields = [];
        $this->dataTableImportMapping = [];
        $this->dataTableImportTable = null;
    }

    /**
     * Which step $builder's import modal is at: the background import ("job"), mapping the file's columns
     * ("mapping"), or sending a file ("upload") when what's on hand belongs to another table or to none.
     */
    public function dataTableImportStep(DataTableBuilder $builder): string
    {
        return match (true) {
            isset($this->dataTableImportJobs[$builder->key]) => 'job',
            $this->dataTableImportTable === $builder->key && $this->dataTableImportHeader !== [] => 'mapping',
            default => 'upload',
        };
    }

    protected function requireImportConfiguration(DataTableBuilder $builder, string $key): ImportConfiguration
    {
        $config = $builder->importConfiguration();

        if (! $config) {
            throw new LogicException("Data table [{$key}] is not importable.");
        }

        return $config;
    }

    /**
     * The importer refuses a mapping with no field or with a field picked twice, but it runs in the queue, where
     * all the user would see is "the import failed": checked here first, the error lands under the selects.
     */
    protected function validateDataTableImportMapping(ImportConfiguration $config): void
    {
        $messages = $this->dataTableImportMappingErrors($config, requireOne: true);

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Each select is checked as soon as it changes: a field picked twice is flagged under both selects
     * right away, instead of when the import is run.
     */
    public function updatedDataTableImportMapping(): void
    {
        if ($this->dataTableImportTable === null) {
            return;
        }

        $config = $this->requireImportConfiguration($this->resolveDataTableBuilder($this->dataTableImportTable), $this->dataTableImportTable);

        $this->resetErrorBag(['dataTableImportMapping', ...array_map(
            static fn (int|string $position): string => "dataTableImportMapping.{$position}",
            array_keys($this->dataTableImportMapping),
        )]);

        foreach ($this->dataTableImportMappingErrors($config, requireOne: false) as $field => $message) {
            $this->addError($field, $message);
        }
    }

    /**
     * @return array<string, string> The error of each select (by its model) that the mapping fails on.
     */
    protected function dataTableImportMappingErrors(ImportConfiguration $config, bool $requireOne): array
    {
        $mapping = new ColumnMapping($this->dataTableImportMappingByHeader(), array_keys($config->fields()));

        if ($requireOne && $mapping->mappedFields() === []) {
            return ['dataTableImportMapping' => __('Match at least one file column to a field.')];
        }

        $unmatched = $requireOne ? array_diff_key($config->requiredFields(), array_flip($mapping->mappedFields())) : [];

        if ($unmatched !== []) {
            return ['dataTableImportMapping' => __('Match a file column to each required field: :fields.', [
                'fields' => implode(', ', array_map(static fn (ImportField $field): string => __($field->getLabel()), $unmatched)),
            ])];
        }

        $duplicates = $mapping->duplicateTargets();
        $messages = [];

        foreach ($this->dataTableImportMapping as $position => $field) {
            if (in_array($field, $duplicates, true)) {
                $messages["dataTableImportMapping.{$position}"] = __('This field is already matched to another file column.');
            }
        }

        return $messages;
    }

    protected function validateDataTableImportFile(): void
    {
        // Under the file input's own name, where its error shows.
        Validator::make(
            ['dataTableImportFile' => $this->dataTableImportFile],
            ['dataTableImportFile' => [
                'required',
                'file',
                // By name and by content: what mimes: guesses from the content alone calls a CSV with ";", a BOM or
                // a single column plain text, the CSV this package itself exports for a decimal-comma locale.
                'extensions:'.implode(',', $this->availableDataTableImportFormats()),
                'mimetypes:'.implode(',', $this->dataTableImportMimeTypes()),
                'max:'.(int) config('datatable.import.max_file_size', 10240),
            ]],
        )->validate();
    }

    /**
     * @return array<int, string>
     */
    protected function dataTableImportMimeTypes(): array
    {
        return collect($this->availableDataTableImportFormats())
            ->flatMap(static fn (string $format): array => match ($format) {
                'csv' => ['text/*', 'application/csv', 'application/vnd.ms-excel'],
                // A zip is what an older libmagic calls an XLSX file.
                'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
                default => [],
            })
            ->all();
    }
}
