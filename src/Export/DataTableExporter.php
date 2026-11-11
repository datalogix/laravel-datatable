<?php

namespace Datalogix\DataTable\Export;

use Closure;
use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\Writers\ExportWriter;

class DataTableExporter
{
    public function run(
        DataTableBuilder $builder,
        ExportConfiguration $config,
        ExportWriter $writer,
        ?DataTableState $state = null,
        ?array $recordKeys = null,
        ?array $columns = null,
        ?Closure $onChunkWritten = null,
    ): void {
        $exportColumns = $this->resolveColumns($builder, $config, $columns);

        // A float becomes text with the `precision` setting, 14 digits by default: 123456789012.345 would be written
        // as 123456789012.35. 15 is what a spreadsheet keeps, and still writes 0.1 + 0.2 as 0.3.
        $precision = ini_set('precision', '15');

        $writer->open();

        try {
            $writer->writeHeader(array_map(static fn (Column $column): string => __($column->getLabel()), $exportColumns));

            // In the order the table shows them, sort included: by offset, chunk after chunk, on the table's own
            // ORDER BY (whose primary key tiebreaker keeps the pages from overlapping, see applyStableSort()).
            $state ??= DataTableState::fromArray([]);
            $query = $recordKeys !== null ? $builder->selectedRecordsQuery($recordKeys, $state) : $builder->apply($state);

            if (($query->getQuery()->orders ?? []) === []) {
                $query->orderBy($query->getModel()->getQualifiedKeyName());
            }

            $chunkSize = $config->getChunkSize();
            $written = 0;

            foreach ($query->lazy($chunkSize) as $row) {
                $writer->writeRow($this->rowValues($exportColumns, $row));

                // How far it got, once per chunk: a job reports its progress there, and stops if it was cancelled.
                $written++;

                if ($onChunkWritten && $written % $chunkSize === 0) {
                    $onChunkWritten($written);
                }
            }

            if ($onChunkWritten && $written % $chunkSize !== 0) {
                $onChunkWritten($written);
            }
        } finally {
            $writer->close();

            if ($precision !== false) {
                ini_set('precision', $precision);
            }
        }
    }

    /**
     * The exportable columns, in the order of $selectedColumns when given (the user's own), else as declared.
     */
    protected function resolveColumns(DataTableBuilder $builder, ExportConfiguration $config, ?array $selectedColumns): array
    {
        $columns = [];

        foreach ($builder->columns() as $column) {
            if ($config->isColumnExportable($column->name())) {
                $columns[$column->name()] = $column;
            }
        }

        if ($selectedColumns === null) {
            return array_values($columns);
        }

        $selected = [];

        foreach ($selectedColumns as $name) {
            if (is_string($name) && isset($columns[$name])) {
                $selected[$name] = $columns[$name];
            }
        }

        return array_values($selected);
    }

    protected function rowValues(array $columns, mixed $row): array
    {
        return array_map(static fn (Column $column) => $column->exportValue($row), $columns);
    }
}
