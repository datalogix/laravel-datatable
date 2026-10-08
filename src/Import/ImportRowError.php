<?php

namespace Datalogix\DataTable\Import;

class ImportRowError
{
    public function __construct(
        public readonly int $rowNumber,
        public readonly array $rawData,
        public readonly array $messages,
    ) {}
}
