<?php

namespace Datalogix\DataTable\Events;

use Datalogix\DataTable\Import\ImportResult;

class DataTableImportFinished
{
    use DispatchesSafely;

    public function __construct(
        public readonly string $importId,
        public readonly string $dataTableKey,
        public readonly ImportResult $result,
        public readonly ?string $errorReportPath = null,
        public readonly ?string $errorReportDisk = null,
    ) {}
}
