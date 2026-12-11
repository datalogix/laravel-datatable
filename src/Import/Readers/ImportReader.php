<?php

namespace Datalogix\DataTable\Import\Readers;

use Generator;

interface ImportReader
{
    public function header(): array;

    public function chunks(int $size): Generator;
}
