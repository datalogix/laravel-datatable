<?php

namespace Datalogix\DataTable\Import\Readers;

use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\OptionalDependency;
use Generator;
use League\Csv\CharsetConverter;
use League\Csv\Reader;

class CsvImportReader implements ImportReader
{
    protected ?string $delimiter = null;

    protected ?bool $utf8 = null;

    public function __construct(protected string $path)
    {
        static::assertSupported();
    }

    public static function isSupported(): bool
    {
        return OptionalDependency::isAvailable(Reader::class);
    }

    public static function assertSupported(): void
    {
        OptionalDependency::require(Reader::class, 'league/csv', 'import DataTable data from CSV');
    }

    public function header(): array
    {
        return $this->makeReader()->getHeader();
    }

    public function chunks(int $size): Generator
    {
        $chunk = [];

        foreach ($this->makeReader()->getRecords() as $record) {
            $chunk[] = $record;

            if (count($chunk) >= $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    /**
     * Reads the file the way Excel may have saved it (see CsvDialect): with whatever delimiter its header
     * uses, and converted from Windows-1252 when it isn't valid UTF-8, which would otherwise come out as
     * broken strings that can't even be sent back to the browser.
     */
    protected function makeReader(): Reader
    {
        $reader = Reader::from($this->path, 'r');
        $reader->setDelimiter($this->delimiter ??= CsvDialect::detectDelimiter($this->headerLine()));

        if (! ($this->utf8 ??= $this->isUtf8())) {
            CharsetConverter::addTo($reader, 'Windows-1252', 'UTF-8');
        }

        $reader->setHeaderOffset(0);

        return $reader;
    }

    /**
     * Checked a block at a time rather than by reading the whole file into memory. A character can be split
     * between two blocks: the start of one left incomplete at the end is held back for the next block.
     */
    protected function isUtf8(): bool
    {
        $stream = fopen($this->path, 'r');
        $carry = '';

        try {
            while (! feof($stream)) {
                $block = $carry.fread($stream, 65536);
                $cut = self::incompleteTailLength($block);
                $carry = $cut > 0 ? substr($block, -$cut) : '';

                if (! mb_check_encoding($cut > 0 ? substr($block, 0, -$cut) : $block, 'UTF-8')) {
                    return false;
                }
            }

            return $carry === '';
        } finally {
            fclose($stream);
        }
    }

    /**
     * How many bytes at the end of $block start a multi-byte character that isn't complete yet.
     */
    protected static function incompleteTailLength(string $block): int
    {
        for ($length = 1; $length <= min(3, strlen($block)); $length++) {
            $byte = ord($block[strlen($block) - $length]);

            if (($byte & 0xC0) === 0x80) {
                continue;
            }

            $expected = match (true) {
                $byte >= 0xF0 => 4,
                $byte >= 0xE0 => 3,
                $byte >= 0xC0 => 2,
                default => 1,
            };

            return $expected > $length ? $length : 0;
        }

        return 0;
    }

    protected function headerLine(): string
    {
        $stream = fopen($this->path, 'r');
        $line = (string) fgets($stream);
        fclose($stream);

        return $line;
    }
}
