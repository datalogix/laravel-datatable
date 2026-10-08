<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\ColumnMapping;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportErrorReportWriter;
use Datalogix\DataTable\Import\ImportField;
use Datalogix\DataTable\Import\Readers\ImportReaderFactory;
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\DiskDownload;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Csv\Exception as CsvException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use LogicException;
use OpenSpout\Common\Exception\OpenSpoutException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

trait InteractsWithDataTableImport
{
    use WithFileUploads;

    protected const IMPORT_FORMAT_LABELS = ['csv' => 'CSV', 'xlsx' => 'XLSX'];

    public $dataTableImportFile = null;

    public array $dataTableImportHeader = [];

    public array $dataTableImportFields = [];

    /**
     * The field chosen for each file column, by the column's position in $dataTableImportHeader. By position,
     * not by header: the select binds to "dataTableImportMapping.<key>", and a header like "Qtd." or "Obs."
     * would turn into a nested path there. Keys that are header names are still read as such.
     *
     * @var array<int|string, string>
     */
    public array $dataTableImportMapping = [];

    /**
     * Server-set only: whoever holds a finished job's id can download its file, so the client must not be able to point it elsewhere.
     */
    #[Locked]
    public ?string $dataTableImportId = null;

    #[Locked]
    public ?array $dataTableImportStatus = null;

    /**
     * The key of the table the file being mapped, or the background import, belongs to: the import properties
     * are the component's, so with two importable tables only that one's modal shows them.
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
        return array_intersect_key(self::IMPORT_FORMAT_LABELS, array_flip($this->availableDataTableImportFormats()));
    }

    public function prepareDataTableImport(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireImportConfiguration($builder, $key);

        if (! $config->authorized($builder)) {
            abort(403);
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
        } catch (CsvException|OpenSpoutException $exception) {
            throw new LogicException("The uploaded file could not be read as a valid [{$extension}] file.", previous: $exception);
        }

        // Rows are read by header name: two columns by one name can't both be read (the job would fail on it).
        $duplicates = array_unique(array_diff_assoc($header, array_unique($header)));

        if ($duplicates !== []) {
            throw ValidationException::withMessages([
                'dataTableImportFile' => __('The file has more than one column named :name.', ['name' => implode(', ', $duplicates)]),
            ]);
        }

        $this->dataTableImportTable = $builder->key;
        $this->dataTableImportHeader = $this->filterDataTableImportHeader($header, $config);
        $this->dataTableImportFields = array_map(
            static fn (ImportField $field): array => ['name' => $field->name(), 'label' => $field->getLabel()],
            array_values($config->fields()),
        );
        $this->dataTableImportMapping = $this->guessDataTableImportMapping($this->dataTableImportHeader, $config);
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

        $normalizedPrimaryKey = self::normalizeDataTableImportText($primaryKey);

        return array_values(array_filter(
            $headers,
            static fn (string $header): bool => self::normalizeDataTableImportText($header) !== $normalizedPrimaryKey,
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
            $fieldsByNormalizedName[self::normalizeDataTableImportText($field->name())] ??= $field->name();
            $fieldsByNormalizedName[self::normalizeDataTableImportText(__($field->name()))] ??= $field->name();
            $fieldsByNormalizedName[self::normalizeDataTableImportText($field->getLabel())] ??= $field->name();
        }

        $mapping = [];

        foreach ($headers as $position => $header) {
            $mapping[$position] = $fieldsByNormalizedName[self::normalizeDataTableImportText($header)] ?? '';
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
            $mapping[$header] = (string) $field;
        }

        return $mapping;
    }

    public function runDataTableImport(string $key): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireImportConfiguration($builder, $key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        ImportErrorReportWriter::assertSupported();

        // The mapping on hand was made for another table's fields.
        if ($this->dataTableImportTable !== null && $this->dataTableImportTable !== $builder->key) {
            throw new LogicException("The file being imported was prepared for data table [{$this->dataTableImportTable}], not [{$key}].");
        }

        $this->validateDataTableImportFile();

        $extension = strtolower($this->dataTableImportFile->getClientOriginalExtension());

        ImportReaderFactory::assertSupported($extension);

        $this->validateDataTableImportMapping($config);

        $sync = $config->asyncThreshold() !== null
            && $this->countDataTableImportRows($extension, $config->asyncThreshold()) < $config->asyncThreshold();

        $disk = config('datatable.import.disk', 'local');
        $path = $this->dataTableImportFile->storeAs('datatable-imports', Str::uuid().'.'.$extension, $disk);
        $importId = (string) Str::uuid();

        DataTableStatusStore::start('import', $importId);

        $job = new ImportDataTableJob(
            componentName: $this->getName(),
            dataTableKey: $key,
            mountState: MountStateSnapshot::capture($this, $config->mountStateProperties()),
            disk: $disk,
            path: $path,
            format: $extension,
            columnMapping: $this->dataTableImportMappingByHeader(),
            importId: $importId,
            auth: AuthContext::capture(),
        );

        if ($sync) {
            try {
                dispatch_sync($job);
            } catch (Throwable) {
                // Already reported and marked failed by the job's failed(), which the modal shows.
            }
        } else {
            dispatch($job);
        }

        $this->dataTableImportId = $importId;
        $this->dataTableImportTable = $builder->key;
        $this->dataTableImportStatus = null;
        $this->dataTableImportFile = null;
        $this->dataTableImportHeader = [];
        $this->dataTableImportFields = [];
        $this->dataTableImportMapping = [];

        if ($sync) {
            $this->refreshDataTableImportStatus();
        }
    }

    /**
     * How many rows the uploaded file has, counting no further than $limit: whether it is small enough to
     * import right away. A file that can't be read counts as big, so the job reports why in the background.
     */
    protected function countDataTableImportRows(string $extension, int $limit): int
    {
        $count = 0;

        try {
            foreach (ImportReaderFactory::make($extension, $this->dataTableImportFile->getRealPath())->chunks($limit) as $chunk) {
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

    public function refreshDataTableImportStatus(): void
    {
        if ($this->dataTableImportId) {
            $this->dataTableImportStatus = DataTableStatusStore::get('import', $this->dataTableImportId);
        }
    }

    public function downloadDataTableImportErrors(): StreamedResponse
    {
        $status = $this->dataTableImportId ? DataTableStatusStore::get('import', $this->dataTableImportId) : null;
        $path = $status['errorReportPath'] ?? null;

        if (! $path) {
            throw new LogicException('No import error report is available for this data table.');
        }

        $disk = $status['errorReportDisk'] ?? config('datatable.import.disk', 'local');

        // Handed out once and then deleted, like a finished export: the status forgets the path so the
        // modal drops its download button instead of offering a file that is gone.
        $status = Arr::except($status, ['status', 'errorReportPath', 'errorReportDisk']);

        DataTableStatusStore::finish('import', $this->dataTableImportId, $status);

        $this->dataTableImportStatus = ['status' => 'finished', ...$status];

        return DiskDownload::once($disk, $path, 'import-errors.csv');
    }

    public function resetDataTableImport(): void
    {
        $this->dataTableImportFile = null;
        $this->dataTableImportHeader = [];
        $this->dataTableImportFields = [];
        $this->dataTableImportMapping = [];
        $this->dataTableImportId = null;
        $this->dataTableImportStatus = null;
        $this->dataTableImportTable = null;
    }

    /**
     * Which step $builder's import modal is at: the background import ("job"), mapping the file's columns
     * ("mapping"), or sending a file ("upload") when what's on hand belongs to another table or to none.
     */
    public function dataTableImportStep(DataTableBuilder $builder): string
    {
        return match (true) {
            $this->dataTableImportTable !== $builder->key => 'upload',
            $this->dataTableImportId !== null => 'job',
            $this->dataTableImportHeader !== [] => 'mapping',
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
        Validator::make(
            ['file' => $this->dataTableImportFile],
            ['file' => [
                'required',
                'file',
                'mimes:'.implode(',', $this->availableDataTableImportFormats()),
                'max:'.(int) config('datatable.import.max_file_size', 10240),
            ]],
        )->validate();
    }
}
