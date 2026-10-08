<?php

namespace Datalogix\DataTable\Import;

use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Support\CsvFormulaGuard;
use DateTimeInterface;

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
        if ($this->writer === null) {
            $this->writer = new CsvExportWriter($this->destination);
            $this->writer->open();
            $this->writer->writeHeader(['row', 'errors', ...$this->header]);
        }

        $this->writer->writeRow([
            $error->rowNumber,
            implode(' | ', $error->messages),
            ...array_map(
                fn (string $column) => CsvFormulaGuard::sanitize($this->cellText($error->rawData[$column] ?? null)),
                $this->header
            ),
        ]);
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
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string) json_encode($value),
        };
    }

    public function wasWritten(): bool
    {
        return $this->writer !== null;
    }

    public function close(): void
    {
        $this->writer?->close();
    }
}
