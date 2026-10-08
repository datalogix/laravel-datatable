<?php

namespace Datalogix\DataTable\Export;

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
    ): void {
        $columns = $this->resolveColumns($builder, $config, $columns);

        $writer->open();

        try {
            $writer->writeHeader(array_map(static fn (Column $column): string => __($column->label()), $columns));

            // In the order the table shows them, sort included: by offset, chunk after chunk, on the table's own
            // ORDER BY (whose primary key tiebreaker keeps the pages from overlapping, see applyStableSort()).
            $state ??= DataTableState::fromArray([]);
            $query = $recordKeys !== null ? $builder->selectedRecordsQuery($recordKeys, $state) : $builder->apply($state);

            if (($query->getQuery()->orders ?? []) === []) {
                $query->orderBy($query->getModel()->getQualifiedKeyName());
            }

            foreach ($query->lazy($config->getChunkSize()) as $row) {
                $writer->writeRow($this->rowValues($columns, $row));
            }
        } finally {
            $writer->close();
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
