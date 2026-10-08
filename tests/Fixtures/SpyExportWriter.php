<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Export\Writers\ExportWriter;
use Throwable;

/**
 * A test-only ExportWriter that records every call it receives, and can
 * optionally throw when writeRow() is invoked, to exercise the
 * try/finally close() guarantee in DataTableExporter::run().
 */
class SpyExportWriter implements ExportWriter
{
    public bool $opened = false;

    public array $headers = [];

    public array $rows = [];

    public bool $closed = false;

    public function __construct(protected ?Throwable $throwOnWriteRow = null) {}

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
        if ($this->throwOnWriteRow !== null) {
            throw $this->throwOnWriteRow;
        }

        $this->rows[] = $row;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
