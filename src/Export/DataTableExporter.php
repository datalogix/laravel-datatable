<?php

namespace Datalogix\DataTable\Export;

use Closure;
use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Export\Writers\ExportWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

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

            // In the order the table shows them, sort included, chunk after chunk on the table's own ORDER BY (whose
            // primary key tiebreaker keeps the pages from overlapping, see applyStableSort()).
            $state ??= DataTableState::fromArray([]);
            $query = $recordKeys !== null ? $builder->selectedRecordsQuery($recordKeys, $state) : $builder->apply($state);

            if (($query->getQuery()->orders ?? []) === []) {
                $query->orderBy($query->getModel()->getQualifiedKeyName());
            }

            $chunkSize = $config->getChunkSize();
            $written = 0;

            foreach ($this->rows($query, $chunkSize) as $row) {
                $writer->writeRow($this->rowValues($exportColumns, $row));

                // How far it got, once per chunk: a job reports its progress there, and stops if it was cancelled.
                $written++;

                if ($onChunkWritten instanceof Closure && $written % $chunkSize === 0) {
                    $onChunkWritten($written);
                }
            }

            if ($onChunkWritten instanceof Closure && $written % $chunkSize !== 0) {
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
     * Sorted by the primary key alone, a chunk starts after the last key read (WHERE id > ?), so the last one
     * costs what the first did. Any other sort reads by offset, which goes through every row before it. So does a
     * query with a join (another table's id may take the key's place in the rows, or repeat it) or one that
     * doesn't select the key as it is: the next chunk can only start after a key the rows carry.
     *
     * @return LazyCollection<int, Model>
     */
    protected function rows(Builder $query, int $chunkSize): LazyCollection
    {
        $base = $query->getQuery();
        $orders = $base->orders ?? [];
        $model = $query->getModel();

        $byKeyOnly = count($orders) === 1
            && ! isset($orders[0]['type'])
            && in_array($orders[0]['column'], [$model->getKeyName(), $model->getQualifiedKeyName()], true)
            && ! $base->groups && ! $base->havings && ! $base->distinct && ! $base->unions && ! $base->joins
            && $base->limit === null && $base->offset === null
            && $this->selectsKey($base->columns, $model);

        if (! $byKeyOnly) {
            return $query->lazy($chunkSize);
        }

        $descending = strtolower((string) ($orders[0]['direction'] ?? 'asc')) === 'desc';
        $query->reorder();

        return $descending
            ? $query->lazyByIdDesc($chunkSize, $model->getQualifiedKeyName(), $model->getKeyName())
            : $query->lazyById($chunkSize, $model->getQualifiedKeyName(), $model->getKeyName());
    }

    /**
     * Whether rows of a query selecting $columns carry the model's key under its own name.
     *
     * @param  array<int, mixed>|null  $columns
     */
    protected function selectsKey(?array $columns, Model $model): bool
    {
        if ($columns === null) {
            return true;
        }

        $selected = array_filter($columns, is_string(...));

        return array_intersect($selected, ['*', $model->getTable().'.*', $model->getKeyName(), $model->getQualifiedKeyName()]) !== [];
    }

    /**
     * The exportable columns, in the order of $selectedColumns when given (the user's own), else as declared.
     */
    protected function resolveColumns(DataTableBuilder $builder, ExportConfiguration $config, ?array $selectedColumns): array
    {
        $columns = [];

        foreach ($builder->getColumns() as $column) {
            if ($config->isColumnExportable($column->getName())) {
                $columns[$column->getName()] = $column;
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
