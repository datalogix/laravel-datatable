<?php

namespace Datalogix\DataTable\Events;

class DataTableExportFinished
{
    use DispatchesSafely;

    public function __construct(
        public readonly string $exportId,
        public readonly string $dataTableKey,
        public readonly string $disk,
        public readonly string $path,
    ) {}
}
