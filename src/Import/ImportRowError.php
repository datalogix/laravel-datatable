<?php

namespace Datalogix\DataTable\Import;

class ImportRowError
{
    public function __construct(
        /**
         * The row in the file: its number, or "Sheet2!5" for a row of a following sheet of an XLSX file.
         */
        public readonly int|string $rowNumber,
        public readonly array $rawData,
        public readonly array $messages,
    ) {}
}
