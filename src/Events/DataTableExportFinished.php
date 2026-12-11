<?php

namespace Datalogix\DataTable\Events;

/**
 * @phpstan-consistent-constructor
 */
class DataTableExportFinished
{
    use DispatchesSafely;

    /**
     * @param  string|null  $filename  The name the user downloads the file under ($path's own name is a UUID).
     * @param  array{guard: string, id: mixed}|null  $startedBy  Who started the export (see AuthContext): a queued listener has no logged-in user.
     */
    public function __construct(
        public readonly string $exportId,
        public readonly string $dataTableKey,
        public readonly string $disk,
        public readonly string $path,
        public readonly ?string $filename = null,
        public readonly ?string $componentName = null,
        public readonly ?array $startedBy = null,
    ) {}
}
