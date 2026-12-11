<?php

namespace Datalogix\DataTable\Livewire\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Events\DataTableExportFinished;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportFile;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Http\DataTableDownloadController;
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\DataTableStatusStore;
use Datalogix\DataTable\Support\MountStateSnapshot;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use LogicException;
use Throwable;

trait InteractsWithDataTableExport
{
    use InteractsWithDataTableJobs;

    /**
     * The background export of each table, by table key: its job id and its last known status. Every table has its
     * own, so a second table's export doesn't take the place of the first one's.
     *
     * Server-set only: whoever holds a finished job's id can download its file, so the client must not be able to
     * point it elsewhere.
     *
     * @var array<string, array{id: string, status: array<string, mixed>|null}>
     */
    #[Locked]
    public array $dataTableExportJobs = [];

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
     * Fills the export modal's form: the rows, the columns ticked and their order, the format and separator.
     *
     * @param  array<int, int|string>|null  $recordKeys  The selected rows ("Export selected" in the bulk bar), or null for every row.
     * @param  array<int, string>|null  $layout  The columns the user sees, in the order they see them: the export starts
     *                                           with those ticked, in that order. Null: every exportable column, as declared.
     */
    public function prepareDataTableExport(string $key, ?array $recordKeys = null, ?array $layout = null): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireExportConfiguration($builder);

        if (! $config->isAuthorized($builder)) {
            abort(403);
        }

        $this->dataTableExportRecordKeys = $recordKeys === null ? null : $builder->normalizeRecordKeys($recordKeys);

        $exportable = $this->exportableDataTableColumnNames($builder, $config);

        // Only names of exportable columns count, whatever the client sent.
        $visible = $layout === null ? $exportable : array_values(array_intersect(array_filter($layout, is_string(...)), $exportable));

        $this->dataTableExportColumnOrder = array_values(array_unique([...$visible, ...$exportable]));
        $this->dataTableExportColumns = $visible;

        $this->dataTableExportFormat = $this->availableDataTableExportFormats()[0] ?? 'csv';
        $this->dataTableExportDelimiter = CsvDialect::exportDelimiter();
    }

    /**
     * What the page calls as $key's export modal opens: prepareDataTableExport() with the rows and layout the page
     * has just set in $dataTableExportRecordKeys and $dataTableExportColumnOrder. The table key is then the call's
     * only argument, the one thing a wire:target can match, so only this table's buttons show it loading.
     */
    public function openDataTableExport(string $key): void
    {
        $this->prepareDataTableExport($key, $this->dataTableExportRecordKeys, $this->dataTableExportColumnOrder ?: null);

        // A refusal from the last time the modal was open is not about this form.
        $this->resetErrorBag('dataTableExportColumns');

        // A background export shows as it is now, not as it was when the modal was last open.
        $this->refreshDataTableExportStatus();
    }

    /**
     * The exportable columns of $builder, in the order the modal lists them.
     *
     * @return array<int, Column>
     */
    public function dataTableExportColumnsInOrder(DataTableBuilder $builder): array
    {
        $config = $builder->getExportConfiguration();
        $exportable = $config instanceof ExportConfiguration ? array_flip($this->exportableDataTableColumnNames($builder, $config)) : [];
        $columns = [];

        foreach ($builder->getColumns() as $column) {
            if (isset($exportable[$column->getName()])) {
                $columns[$column->getName()] = $column;
            }
        }

        // A client-set property: anything but a column name is ignored.
        $ordered = array_intersect_key(array_flip(array_filter($this->dataTableExportColumnOrder, is_string(...))), $columns);

        return array_values(array_replace($ordered, $columns));
    }

    /**
     * @return array<string, string>
     */
    public function availableDataTableExportDelimiterOptions(): array
    {
        $labels = [
            ',' => __('Comma (,)'),
            ';' => __('Semicolon (;), for Excel in languages with a decimal comma'),
            "\t" => __('Tab'),
            '|' => __('Pipe (|)'),
        ];

        $options = [];

        // The configured separator is among them even when it is another one, so the select never shows a
        // separator the file isn't written with.
        foreach (CsvDialect::exportDelimiters() as $delimiter) {
            $options[$delimiter] = $labels[$delimiter] ?? __('Configured (:delimiter)', ['delimiter' => $delimiter]);
        }

        return $options;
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
        $formats = $this->availableDataTableExportFormats();

        return array_combine($formats, array_map(strtoupper(...), $formats));
    }

    /**
     * What the export modal's button calls: exportDataTable() with the format, rows, columns (in the user's
     * order) and separator picked in the modal. Its only argument is the table key, the one thing a wire:target
     * can match, so only this table's button shows it loading.
     */
    public function runDataTableExport(string $key): void
    {
        $this->exportDataTable(
            $key,
            $this->dataTableExportFormat,
            $this->dataTableExportRecordKeys,
            array_values(array_filter($this->dataTableExportColumnOrder, fn (mixed $name): bool => in_array($name, $this->dataTableExportColumns, true))),
            $this->dataTableExportDelimiter,
        );
    }

    /**
     * Exports the rows to a file on the export disk: in the request, then the browser goes to its download URL
     * (see DataTableDownloadController), or in a queued job when every row is exported and they are at least
     * the async() threshold. A selection is always exported in the request.
     */
    public function exportDataTable(string $key, string $format = 'csv', ?array $recordKeys = null, ?array $columns = null, ?string $delimiter = null): void
    {
        $builder = $this->resolveDataTableBuilder($key);
        $config = $this->requireExportConfiguration($builder);

        if (! $config->isAuthorized($builder)) {
            abort(403);
        }

        $format = strtolower($format);

        ExportWriterFactory::assertSupported($format);

        if ($columns !== null && array_intersect(array_filter($columns, is_string(...)), $this->exportableDataTableColumnNames($builder, $config)) === []) {
            throw ValidationException::withMessages(['dataTableExportColumns' => __('Choose at least one column to export.')]);
        }

        // Checked before the file is written: a refusal is an error the modal shows, not a broken download.
        $recordKeys = $recordKeys === null ? null : $builder->normalizeRecordKeys($recordKeys);

        // The selection too comes out sorted the way the table shows it.
        $state = $this->resolveDataTableState($builder);

        if ($recordKeys === null && $config->getAsyncThreshold() !== null && $this->dataTableExportThresholdQuery($builder->apply($state), $config->getAsyncThreshold())->exists()) {
            $this->dispatchDataTableExportJob($builder, $config, $builder->key, $format, $state, $columns, $delimiter);

            return;
        }

        // Written in the request, then streamed from the disk: a file returned from a Livewire action would be
        // read whole into memory and sent inside the component's response.
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId, queued: false);

        try {
            $file = ExportFile::write($builder, $config, $exportId, $format, $state, $recordKeys, $columns, $delimiter);
        } catch (Throwable $exception) {
            DataTableStatusStore::forget('export', $exportId);

            throw $exception;
        }

        DataTableStatusStore::finish('export', $exportId, $file);
        DataTableExportFinished::dispatchSafely(
            exportId: $exportId,
            dataTableKey: $builder->key,
            disk: $file['disk'],
            path: $file['path'],
            filename: $file['filename'],
            componentName: $this->getName(),
            startedBy: AuthContext::capture(),
        );

        $this->redirect(DataTableDownloadController::url('export', $exportId));
    }

    /**
     * Reads the status of $key's background export again, or of every table's when no key is given.
     */
    public function refreshDataTableExportStatus(?string $key = null): void
    {
        $this->refreshDataTableJobStatus('export', $key, $this->dataTableExportGoneMessage());
    }

    /**
     * Where $key's background export is at, for its modal to show without rendering the table (see pollDataTableJob()).
     *
     * @return array{status: string|null, message: string}
     */
    #[Renderless]
    public function pollDataTableExportStatus(string $key): array
    {
        return $this->pollDataTableJob('export', $key, $this->dataTableExportGoneMessage());
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function dataTableExportGoneMessage(): array
    {
        return ['The export is no longer being tracked. Start it again if you still need it.', []];
    }

    /**
     * Sends the browser to a short-lived signed URL that streams the file (see DataTableDownloadController):
     * returned from here, the file would be read whole into memory and sent inside the component's response.
     */
    public function downloadDataTableExport(string $key): void
    {
        $id = $this->dataTableExportJobs[$key]['id'] ?? null;

        if ($id === null) {
            throw new LogicException('No finished export is available for download.');
        }

        $status = DataTableStatusStore::get('export', $id);

        // Still running, failed or cancelled: the modal shows that, the job is left alone.
        if ($status !== null && $status['status'] !== 'finished') {
            $this->refreshDataTableExportStatus($key);

            return;
        }

        // Gone since the modal last looked (expired, pruned): the modal says so instead of a download that fails,
        // and keeps saying so when it is opened again.
        if ($status === null || empty($status['path']) || ! Storage::disk($status['disk'] ?? ExportFile::disk())->exists($status['path'])) {
            $message = ['The export file is no longer available. Start the export again.', []];

            if ($status !== null) {
                DataTableStatusStore::fail('export', $id, $message);
            }

            $this->dataTableExportJobs[$key]['status'] = ['status' => 'failed', 'message' => $message];

            return;
        }

        $this->resetDataTableExport($key);

        $this->redirect(DataTableDownloadController::url('export', $id));
    }

    /**
     * Stops $key's background export: the job stops at its next chunk and leaves no file behind. One already
     * finished or failed is only forgotten.
     */
    public function cancelDataTableExport(string $key): void
    {
        $this->cancelDataTableJob('export', $key);
        $this->resetDataTableExport($key);
    }

    /**
     * Forgets $key's background export (the job itself goes on), or every table's when no key is given. The rows
     * picked for the form ($dataTableExportRecordKeys) stay: "Export selected" may have opened the modal on it.
     */
    public function resetDataTableExport(?string $key = null): void
    {
        $this->forgetDataTableJob('export', $key);
    }

    /**
     * The status of $builder's background export: null right after it started, until it is first read.
     *
     * @return array<string, mixed>|null
     */
    public function dataTableExportStatus(DataTableBuilder $builder): ?array
    {
        return $this->dataTableJobStatus('export', $builder);
    }

    /**
     * @return array<int, string>
     */
    protected function exportableDataTableColumnNames(DataTableBuilder $builder, ExportConfiguration $config): array
    {
        return array_values(array_filter(
            array_map(static fn (Column $column): string => $column->getName(), $builder->getColumns()),
            $config->isColumnExportable(...),
        ));
    }

    protected function requireExportConfiguration(DataTableBuilder $builder): ExportConfiguration
    {
        $config = $builder->getExportConfiguration();

        if (! $config instanceof ExportConfiguration) {
            throw new LogicException("Data table [{$builder->key}] is not exportable.");
        }

        return $config;
    }

    /**
     * The query of the $threshold-th row the table lists: whether it exists, rather than a count of every row, is
     * what sends an export to the queue. No full scan, and no ORDER BY, which Postgres refuses next to count(*). A
     * distinct query is read as a subquery: SQL Server's exists() would make it "select distinct 1", one row.
     */
    protected function dataTableExportThresholdQuery(EloquentBuilder $query, int $threshold): QueryBuilder
    {
        $rows = $query->reorder()->toBase();

        if ($rows->distinct) {
            $rows = $rows->newQuery()->fromSub($rows, 'datatable_rows');
        }

        return $rows->offset($threshold - 1)->limit(1);
    }

    protected function dispatchDataTableExportJob(DataTableBuilder $builder, ExportConfiguration $config, string $key, string $format, DataTableState $state, ?array $columns, ?string $delimiter = null): void
    {
        $exportId = (string) Str::uuid();

        DataTableStatusStore::start('export', $exportId);

        ExportDataTableJob::dispatch(
            componentName: $this->getName(),
            dataTableKey: $key,
            mountState: MountStateSnapshot::capture($this, $config->getMountStateProperties()),
            format: $format,
            state: $state->toArray(),
            columns: $columns,
            exportId: $exportId,
            auth: AuthContext::capture(),
            delimiter: $delimiter,
            locale: app()->getLocale(),
        );

        $this->dataTableExportJobs[$builder->key] = ['id' => $exportId, 'status' => null];
    }

    /**
     * Whether $builder's export modal shows a background export (its progress, its download) instead of the form.
     */
    public function hasDataTableExportJob(DataTableBuilder $builder): bool
    {
        return isset($this->dataTableExportJobs[$builder->key]);
    }
}
