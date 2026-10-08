<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\DataTableExporter;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\DiskDownload;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait InteractsWithDataTableExport
{
    protected const EXPORT_FORMAT_LABELS = ['csv' => 'CSV', 'xlsx' => 'XLSX'];

    /**
     * Server-set only: whoever holds a finished job's id can download its file, so the client must not be able to point it elsewhere.
     */
    #[Locked]
    public ?string $dataTableExportId = null;

    #[Locked]
    public ?array $dataTableExportStatus = null;

    /**
     * The key of the table the background export belongs to: the export properties are the component's, so with
     * two exportable tables only that one's modal shows its progress.
     */
    #[Locked]
    public ?string $dataTableExportTable = null;

    public array $dataTableExportColumns = [];

    /**
     * The exportable columns in the order the user arranged them (dragged, hidden ones last): the order of the
     * modal's checkboxes and of the file's columns.
     *
     * @var array<int, string>
     */
    public array $dataTableExportColumnOrder = [];

    public string $dataTableExportFormat = 'csv';

    /**
     * The rows the export modal exports: the keys picked in the bulk bar, or null for everything the table lists.
     * Checked again on export (normalizeRecordKeys(), the table's own query), so the client may set it.
     *
     * @var array<int, int|string>|null
     */
    public ?array $dataTableExportRecordKeys = null;

    /**
     * The CSV separator picked in the export modal: "," or ";", the one Excel expects where the decimal
     * separator is a comma (pt_BR, de...). Starts at the configured/locale default.
     */
    public ?string $dataTableExportDelimiter = null;

    /**
     * @param  array<int, int|string>|null  $recordKeys  The selected rows ("Export selected" in the bulk bar), or null for every row.
     * @param  array<int, string>|null  $layout  The columns the user sees, in the order they see them: the export starts
     *                                           with those ticked, in that order. Null: every exportable column, as declared.
     */
    public function prepareDataTableExport(string $key, ?array $recordKeys = null, ?array $layout = null): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireExportConfiguration($builder, $key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        $this->dataTableExportRecordKeys = $recordKeys === null ? null : $builder->normalizeRecordKeys($recordKeys);

        $exportable = array_values(array_filter(
            array_map(static fn (Column $column): string => $column->name(), $builder->columns()),
            static fn (string $name): bool => $config->isColumnExportable($name),
        ));

        // Only names of exportable columns count, whatever the client sent.
        $visible = $layout === null ? $exportable : array_values(array_intersect(array_filter($layout, 'is_string'), $exportable));

        $this->dataTableExportColumnOrder = array_values(array_unique([...$visible, ...$exportable]));
        $this->dataTableExportColumns = $visible;

        $this->dataTableExportFormat = $this->availableDataTableExportFormats()[0] ?? 'csv';
        $this->dataTableExportDelimiter = CsvDialect::exportDelimiter();
    }

    /**
     * The exportable columns of $builder, in the order the modal lists them.
     *
     * @return array<int, Column>
     */
    public function dataTableExportColumnsInOrder(DataTableBuilder $builder): array
    {
        $config = $builder->exportConfiguration();
        $columns = [];

        foreach ($builder->columns() as $column) {
            if ($config?->isColumnExportable($column->name())) {
                $columns[$column->name()] = $column;
            }
        }

        $ordered = array_intersect_key(array_flip($this->dataTableExportColumnOrder), $columns);

        return array_values(array_replace($ordered, $columns));
    }

    /**
     * @return array<string, string>
     */
    public function availableDataTableExportDelimiterOptions(): array
    {
        return [
            ',' => __('Comma (,)'),
            ';' => __('Semicolon (;), for Excel in languages with a decimal comma'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function availableDataTableExportFormats(): array
    {
        return ExportWriterFactory::supportedFormats();
    }

    /**
     * @return array<string, string>
     */
    public function availableDataTableExportFormatOptions(): array
    {
        return array_intersect_key(self::EXPORT_FORMAT_LABELS, array_flip($this->availableDataTableExportFormats()));
    }

    public function exportDataTable(string $key, string $format = 'csv', ?array $recordKeys = null, ?array $columns = null, ?string $delimiter = null): StreamedResponse|BinaryFileResponse|null
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireExportConfiguration($builder, $key);

        if (! $config->authorized($builder)) {
            abort(403);
        }

        $format = strtolower($format);

        ExportWriterFactory::assertSupported($format);

        // Checked before anything is sent: a CSV streams, so a refusal from inside the stream would
        // arrive after the headers, as a broken download.
        $recordKeys = $recordKeys === null ? null : $builder->normalizeRecordKeys($recordKeys);

        // The selection too comes out sorted the way the table shows it.
        $state = $this->resolveDataTableState($builder);

        if ($recordKeys === null && $config->asyncThreshold() !== null && $builder->apply($state)->count() >= $config->asyncThreshold()) {
            $this->dispatchDataTableExportJob($builder, $config, $key, $format, $state, $columns, $delimiter);

            return null;
        }

        return $this->streamDataTableExport($builder, $config, $key, $format, $state, $recordKeys, $columns, $delimiter);
    }

    public function refreshDataTableExportStatus(): void
    {
        if ($this->dataTableExportId) {
            $this->dataTableExportStatus = DataTableStatusStore::get('export', $this->dataTableExportId);
        }
    }

    public function downloadDataTableExport(): StreamedResponse
    {
        $status = $this->dataTableExportId ? DataTableStatusStore::claim('export', $this->dataTableExportId) : null;

        $path = $status['path'] ?? null;

        if (! $status || $path === null) {
            throw new LogicException('No finished export is available for download.');
        }

        $disk = $status['disk'] ?? config('datatable.export.disk', 'local');

        $this->resetDataTableExport();

        return DiskDownload::once($disk, $path, $status['filename'] ?? basename($path));
    }

    public function resetDataTableExport(): void
    {
        $this->dataTableExportId = null;
        $this->dataTableExportStatus = null;
        $this->dataTableExportRecordKeys = null;
        $this->dataTableExportTable = null;
    }

    protected function requireExportConfiguration(DataTableBuilder $builder, string $key): ExportConfiguration
    {
        $config = $builder->exportConfiguration();

        if (! $config) {
            throw new LogicException("Data table [{$key}] is not exportable.");
        }

        return $config;
    }

    protected function dispatchDataTableExportJob(DataTableBuilder $builder, ExportConfiguration $config, string $key, string $format, DataTableState $state, ?array $columns, ?string $delimiter = null): void
    {
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId);

        ExportDataTableJob::dispatch(
            componentName: $this->getName(),
            dataTableKey: $key,
            mountState: MountStateSnapshot::capture($this, $config->mountStateProperties()),
            format: $format,
            state: $state->toArray(),
            recordKeys: null,
            columns: $columns,
            exportId: $exportId,
            auth: AuthContext::capture(),
            delimiter: $delimiter,
        );

        $this->dataTableExportId = $exportId;
        $this->dataTableExportTable = $builder->key;
    }

    /**
     * Whether $builder's export modal shows a background export (its progress, its download) instead of the form.
     */
    public function hasDataTableExportJob(DataTableBuilder $builder): bool
    {
        return $this->dataTableExportId !== null && $this->dataTableExportTable === $builder->key;
    }

    protected function streamDataTableExport(DataTableBuilder $builder, ExportConfiguration $config, string $key, string $format, DataTableState $state, ?array $recordKeys, ?array $columns, ?string $delimiter = null): StreamedResponse|BinaryFileResponse
    {
        $filename = Str::slug($builder->name ?: $builder->key).'-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(
                function () use ($builder, $config, $state, $recordKeys, $columns, $delimiter): void {
                    $writer = ExportWriterFactory::make('csv', 'php://output', $delimiter);

                    app(DataTableExporter::class)->run($builder, $config, $writer, $state, $recordKeys, $columns);
                },
                $filename,
                ['Content-Type' => 'text/csv; charset=UTF-8'],
            );
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'datatable-export-');

        LocalPath::registerTemporaryFileCleanup($temporaryPath);

        try {
            $writer = ExportWriterFactory::make($format, $temporaryPath);

            app(DataTableExporter::class)->run($builder, $config, $writer, $state, $recordKeys, $columns);
        } catch (\Throwable $exception) {
            @unlink($temporaryPath);

            throw $exception;
        }

        return response()->download($temporaryPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
