<?php

namespace Datalogix\DataTable\Import;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Import\Readers\ImportReader;
use Datalogix\DataTable\Import\Writers\FastUpsertWriter;
use Datalogix\DataTable\Import\Writers\RowByRowWriter;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Throwable;

/**
 * Reads the file chunk by chunk and turns each row into what the model is filled with (mapped, cast, validated,
 * through fillUsing()); the writers save them (see FastUpsertWriter and RowByRowWriter).
 */
class DataTableImporter
{
    /**
     * The field of each mapped name, looked up once per import rather than once per row and field.
     *
     * @var array<string, ImportField|null>
     */
    protected array $fields = [];

    public function run(
        DataTableBuilder $builder,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        ?Closure $onChunkProcessed = null,
        ?Closure $onRowError = null,
    ): ImportResult {
        $this->fields = [];

        if ($mapping->mappedFields() === []) {
            throw new LogicException('No file columns are mapped to an importable field.');
        }

        if (($duplicates = $mapping->duplicateTargets()) !== []) {
            throw new LogicException('Multiple file columns are mapped to the same field: '.implode(', ', $duplicates).'.');
        }

        // The table's query, built (and its modifyQueryUsing() run) once for the whole import.
        $scope = $builder->getQuery();
        $saveErrors = new SaveErrors;
        $fastUpsert = $config->getStrategy() === UpsertStrategy::Upsert && $config->isFastUpsert()
            ? $this->fastUpsertWriter($scope, $config, $saveErrors)
            : null;
        $rowByRow = new RowByRowWriter($scope, $config, $saveErrors);

        $connection = $scope->getModel()->getConnection();
        $import = fn (): ImportResult => $this->importChunks($connection, $config, $reader, $mapping, $saveErrors, $fastUpsert, $rowByRow, $onChunkProcessed, $onRowError);

        if (! $config->isAtomic()) {
            return $import();
        }

        $connection->beginTransaction();

        try {
            $result = $import();
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        if ($result->hasErrors()) {
            $connection->rollBack();

            return $result->rolledBack();
        }

        $connection->commit();

        return $result;
    }

    protected function fastUpsertWriter(Builder $scope, ImportConfiguration $config, SaveErrors $saveErrors): FastUpsertWriter
    {
        return new FastUpsertWriter($scope, $config, $saveErrors);
    }

    /**
     * Each chunk is one transaction, so its rows commit together instead of one by one (much faster on a big
     * file). A fast upsert writes the chunk's valid rows in a few statements, and leaves the rest to be saved one
     * by one.
     */
    protected function importChunks(
        Connection $connection,
        ImportConfiguration $config,
        ImportReader $reader,
        ColumnMapping $mapping,
        SaveErrors $saveErrors,
        ?FastUpsertWriter $fastUpsert,
        RowByRowWriter $rowByRow,
        ?Closure $onChunkProcessed,
        ?Closure $onRowError,
    ): ImportResult {
        $result = new ImportResult;
        $rowNumber = 1;
        $validator = new RowValidator;

        foreach ($reader->chunks($config->getChunkSize()) as $chunk) {
            $errors = [];

            // A reader may key a chunk by the rows' numbers in the file; a plain list is counted along.
            $rowNumbers = array_is_list($chunk) ? null : array_keys($chunk);

            $counts = $connection->transaction(function () use ($config, $mapping, $validator, $saveErrors, $fastUpsert, $rowByRow, $chunk, $rowNumber, $rowNumbers, &$errors): array {
                $counts = ['created' => 0, 'updated' => 0];
                $valid = [];

                foreach (array_values($chunk) as $index => $rawRow) {
                    $currentRow = $rowNumbers[$index] ?? $rowNumber + $index + 1;

                    // A castUsing() that can't make sense of a value fails its row, not the import.
                    try {
                        $castRow = $this->castRow($config, $mapping->mapRow($rawRow));
                    } catch (Throwable $exception) {
                        $errors[] = $saveErrors->make($currentRow, $rawRow, $exception);

                        continue;
                    }

                    $messages = $validator->validate($config, $castRow);

                    if ($messages !== []) {
                        $errors[] = new ImportRowError($currentRow, $rawRow, $messages);

                        continue;
                    }

                    try {
                        $row = $config->fill($castRow);
                    } catch (Throwable $exception) {
                        $errors[] = $saveErrors->make($currentRow, $rawRow, $exception);

                        continue;
                    }

                    $valid[] = ['line' => $currentRow, 'raw' => $rawRow, 'row' => $row, 'forced' => $this->forced($row, $castRow)];
                }

                if ($fastUpsert instanceof FastUpsertWriter && $valid !== []) {
                    $valid = $fastUpsert->write($valid, $counts, $errors);
                }

                $rowByRow->write($valid, $counts, $errors);

                return $counts;
            });

            // In file order, whichever way each row failed ("Sheet2!5" comes after the rows of the first sheet).
            $order = $rowNumbers === null ? null : array_flip(array_map(strval(...), $rowNumbers));
            usort($errors, static fn (ImportRowError $a, ImportRowError $b): int => $order === null
                ? $a->rowNumber <=> $b->rowNumber
                : $order[(string) $a->rowNumber] <=> $order[(string) $b->rowNumber]);

            foreach ($errors as $error) {
                if ($onRowError instanceof Closure) {
                    $onRowError($error);
                }
            }

            $rowNumber += count($chunk);
            $result = $result->withChunk(count($chunk), $counts['created'], $counts['updated'], count($errors));

            if ($onChunkProcessed instanceof Closure) {
                $onChunkProcessed($result);
            }
        }

        return $result;
    }

    /**
     * What fillUsing() added to the row: it comes from the code, not the file. A value it changes for one of the
     * file's fields is filled like the file's own: a fillUsing() that trims every value must not open the model's
     * guarded attributes to the file. A value to force whatever the file says is left out of the fields (except()).
     */
    protected function forced(array $row, array $castRow): array
    {
        return array_diff_key($row, $castRow);
    }

    protected function castRow(ImportConfiguration $config, array $mappedRow): array
    {
        $cast = [];

        foreach ($mappedRow as $field => $value) {
            if (! array_key_exists($field, $this->fields)) {
                $this->fields[$field] = $config->findField($field);
            }

            $importField = $this->fields[$field];
            $cast[$field] = $importField instanceof ImportField ? $importField->cast($value) : $value;
        }

        return $cast;
    }
}
