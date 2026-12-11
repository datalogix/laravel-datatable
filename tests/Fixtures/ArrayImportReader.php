<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Import\Readers\ImportReader;
use Generator;

class ArrayImportReader implements ImportReader
{
    /**
     * @param  list<array<int|string, array<string, mixed>>>|null  $chunks  Yielded as they are, keys included, instead of cutting $rows.
     */
    public function __construct(
        protected array $header,
        protected array $rows = [],
        protected ?array $chunks = null,
    ) {}

    /**
     * A reader whose chunks are keyed by the rows' places in the file, as the real readers key them.
     */
    public static function keyed(array $header, array ...$chunks): self
    {
        return new self($header, chunks: $chunks);
    }

    public function header(): array
    {
        return $this->header;
    }

    public function chunks(int $size): Generator
    {
        if ($this->chunks !== null) {
            yield from $this->chunks;

            return;
        }

        foreach (array_chunk($this->rows, max(1, $size)) as $chunk) {
            yield $chunk;
        }
    }
}
