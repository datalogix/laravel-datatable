<?php

namespace Datalogix\DataTable\Export\Writers;

use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\CsvFormulaGuard;
use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Support\OptionalDependency;
use League\Csv\Writer;

class CsvExportWriter implements ExportWriter
{
    protected ?Writer $writer = null;

    /** @var resource|null */
    protected $stream = null;

    protected string $decimalSeparator = '.';

    /**
     * @param  string|null  $delimiter  One of CsvDialect::exportDelimiters(), else the configured/locale default.
     */
    public function __construct(protected string $destination, protected ?string $delimiter = null)
    {
        static::assertSupported();
    }

    public static function isSupported(): bool
    {
        return OptionalDependency::isAvailable(Writer::class);
    }

    public static function assertSupported(): void
    {
        OptionalDependency::require(Writer::class, 'league/csv', 'export DataTable data as CSV');
    }

    public function open(): void
    {
        LocalPath::ensureParentDirectoryExists($this->destination);

        // Opened here rather than by the Writer, which has no way to write a BOM into a stream it owns.
        $this->stream = fopen($this->destination, 'w+');

        if (CsvDialect::exportBom()) {
            fwrite($this->stream, CsvDialect::BOM);
        }

        $delimiter = CsvDialect::exportDelimiter($this->delimiter);
        $this->decimalSeparator = CsvDialect::decimalSeparator($delimiter);

        $this->writer = Writer::from($this->stream);
        $this->writer->setDelimiter($delimiter);
    }

    public function writeHeader(array $headings): void
    {
        $this->writer?->insertOne(CsvFormulaGuard::sanitizeRow($headings));
    }

    public function writeRow(array $row): void
    {
        // After the guard: a number is no formula, and "-12,5" isn't numeric to it.
        $this->writer?->insertOne(array_map($this->localizeNumber(...), CsvFormulaGuard::sanitizeRow($row)));
    }

    protected function localizeNumber(mixed $cell): mixed
    {
        return is_float($cell) && $this->decimalSeparator !== '.' ? str_replace('.', $this->decimalSeparator, (string) $cell) : $cell;
    }

    public function close(): void
    {
        $this->writer = null;

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
    }
}
