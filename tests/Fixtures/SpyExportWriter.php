<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Export\Writers\ExportWriter;
use Throwable;

/**
 * A test-only ExportWriter that records whether it was opened and closed and
 * the header it was given, and throws when writeRow() is invoked, to exercise
 * the try/finally close() guarantee in DataTableExporter::run().
 */
class SpyExportWriter implements ExportWriter
{
    public bool $opened = false;

    public array $headers = [];

    public bool $closed = false;

    public function __construct(protected Throwable $throwOnWriteRow) {}

    public function open(): void
    {
        $this->opened = true;
    }

    public function writeHeader(array $headings): void
    {
        $this->headers = $headings;
    }

    public function writeRow(array $row): void
    {
        throw $this->throwOnWriteRow;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
