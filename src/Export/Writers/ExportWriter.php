<?php

namespace Datalogix\DataTable\Export\Writers;

interface ExportWriter
{
    public function open(): void;

    public function writeHeader(array $headings): void;

    public function writeRow(array $row): void;

    public function close(): void;
}
