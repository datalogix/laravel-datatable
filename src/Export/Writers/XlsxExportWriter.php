<?php

namespace Datalogix\DataTable\Export\Writers;

use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Support\OptionalDependency;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class XlsxExportWriter implements ExportWriter
{
    protected ?XlsxWriter $writer = null;

    public function __construct(protected string $destination)
    {
        static::assertSupported();
    }

    public static function isSupported(): bool
    {
        return OptionalDependency::isAvailable(XlsxWriter::class);
    }

    public static function assertSupported(): void
    {
        OptionalDependency::require(XlsxWriter::class, 'openspout/openspout', 'export DataTable data as XLSX');
    }

    public function open(): void
    {
        LocalPath::ensureDirectoryExists($this->destination);

        $this->writer = new XlsxWriter;
        $this->writer->openToFile($this->destination);
    }

    public function writeHeader(array $headings): void
    {
        $this->writer?->addRow(Row::fromValues($headings));
    }

    public function writeRow(array $row): void
    {
        $this->writer?->addRow(Row::fromValues($row));
    }

    public function close(): void
    {
        $this->writer?->close();
        $this->writer = null;
    }
}
