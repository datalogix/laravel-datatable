<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Import\Readers\ImportReader;
use Generator;

class ArrayImportReader implements ImportReader
{
    public function __construct(
        protected array $header,
        protected array $rows
    ) {}

    public function header(): array
    {
        return $this->header;
    }

    public function chunks(int $size): Generator
    {
        foreach (array_chunk($this->rows, max(1, $size)) as $chunk) {
            yield $chunk;
        }
    }
}
