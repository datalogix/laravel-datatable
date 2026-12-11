<?php

namespace Datalogix\DataTable\Export\Writers;

use Datalogix\DataTable\Support\LocalPath;
use Datalogix\DataTable\Support\OpenSpoutOptions;
use Datalogix\DataTable\Support\OptionalDependency;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class XlsxExportWriter implements ExportWriter
{
    /**
     * The most characters an Excel cell holds: openspout refuses a longer one, which would fail the whole export.
     */
    public const MAX_CELL_LENGTH = 32767;

    /**
     * The most rows an Excel sheet holds.
     */
    public const MAX_SHEET_ROWS = 1048576;

    protected ?XlsxWriter $writer = null;

    /**
     * @var array<int, mixed>|null
     */
    protected ?array $headings = null;

    protected int $sheetRows = 0;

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
        LocalPath::ensureParentDirectoryExists($this->destination);

        // A sheet that fills up is followed by a new one here, with the header again, not by openspout on its own.
        $this->writer = new XlsxWriter(OpenSpoutOptions::make(Options::class, ['SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY' => false]));
        $this->writer->openToFile($this->destination);
        $this->sheetRows = 0;
    }

    public function writeHeader(array $headings): void
    {
        $this->headings = $headings;
        $this->addRow($headings);
    }

    public function writeRow(array $row): void
    {
        if ($this->writer instanceof Writer && $this->sheetRows >= static::MAX_SHEET_ROWS) {
            $this->writer->addNewSheetAndMakeItCurrent();
            $this->sheetRows = 0;

            if ($this->headings !== null) {
                $this->addRow($this->headings);
            }
        }

        $this->addRow($row);
    }

    protected function addRow(array $values): void
    {
        if (! $this->writer instanceof Writer) {
            return;
        }

        $this->writer->addRow($this->row($values));
        $this->sheetRows++;
    }

    /**
     * Every string as a text cell: Row::fromValues() turns a string starting with "=" into a live formula, so
     * a user's "=HYPERLINK(...)" would run when the file is opened. Numbers, booleans and dates keep their type.
     *
     * @param  array<int, mixed>  $values
     */
    protected function row(array $values): Row
    {
        return new Row(array_map(
            static fn (mixed $value): Cell => is_string($value)
                ? new StringCell(mb_strlen($value) > static::MAX_CELL_LENGTH ? mb_substr($value, 0, static::MAX_CELL_LENGTH) : $value, null)
                : Cell::fromValue($value),
            array_values($values),
        ));
    }

    public function close(): void
    {
        $this->writer?->close();
        $this->writer = null;
    }
}
