<?php

namespace Datalogix\DataTable\Import;

use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use DateTimeInterface;
use Stringable;

class ImportErrorReportWriter
{
    protected ?CsvExportWriter $writer = null;

    public function __construct(protected string $destination, protected array $header) {}

    public static function assertSupported(): void
    {
        CsvExportWriter::assertSupported();
    }

    public function writeError(ImportRowError $error): void
    {
        if (! $this->writer instanceof CsvExportWriter) {
            $this->writer = new CsvExportWriter($this->destination);
            $this->writer->open();
            $this->writer->writeHeader([$this->reportColumn('row'), $this->reportColumn('errors'), ...$this->header]);
        }

        $this->writer->writeRow([
            $error->rowNumber,
            implode(' | ', $error->messages),
            ...array_map(
                fn (string $column) => $this->cellText($error->rawData[$column] ?? null),
                $this->header
            ),
        ]);
    }

    /**
     * The report's own column, named so that it doesn't repeat one of the file's: a report with two columns of
     * one name couldn't be imported again once corrected.
     */
    protected function reportColumn(string $name): string
    {
        while (in_array($name, $this->header, true)) {
            $name = '_'.$name;
        }

        return $name;
    }

    /**
     * A reader may hand over more than strings (a date object, a bool...): a report must never fail
     * over the very row it is reporting.
     */
    protected function cellText(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string) json_encode($value),
        };
    }

    public function close(): void
    {
        $this->writer?->close();
    }
}
