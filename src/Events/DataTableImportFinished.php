<?php

namespace Datalogix\DataTable\Events;

use Datalogix\DataTable\Import\ImportResult;

/**
 * @phpstan-consistent-constructor
 */
class DataTableImportFinished
{
    use DispatchesSafely;

    /**
     * @param  array{guard: string, id: mixed}|null  $startedBy  Who started the import (see AuthContext): a queued listener has no logged-in user.
     */
    public function __construct(
        public readonly string $importId,
        public readonly string $dataTableKey,
        public readonly ImportResult $result,
        public readonly ?string $errorReportPath = null,
        public readonly ?string $errorReportDisk = null,
        public readonly ?string $componentName = null,
        public readonly ?array $startedBy = null,
    ) {}
}
