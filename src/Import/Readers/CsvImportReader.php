<?php

namespace Datalogix\DataTable\Import\Readers;

use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Support\CsvFormulaGuard;
use Datalogix\DataTable\Support\OptionalDependency;
use Generator;
use League\Csv\CharsetConverter;
use League\Csv\Reader;
use League\Csv\SyntaxError;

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

    /**
     * The first row that isn't blank, without the empty cells Excel leaves at its end ("name;email;;"): no
     * header to map them by, and as two columns named "" they would read as a duplicate. An exported header
     * comes back as it was, like the values ("'-Discount" is "-Discount" again).
     */
    public function header(): array
    {
        $firstRecord = [];

        foreach ($this->makeReader()->getRecords() as $record) {
            if (! static::isBlank($record)) {
                $firstRecord = $record;

                break;
            }
        }

        $header = ImportHeader::withoutTrailingBlanks(array_map(
            static fn (mixed $name): string => static::withoutFormulaGuard((string) $name),
            $firstRecord,
        ));

        // An empty file, or nothing but blank lines: no header, as league/csv itself would say.
        if ($header === []) {
            throw SyntaxError::dueToHeaderNotFound(0);
        }

        return $header;
    }

    /**
     * Each chunk is keyed by the rows' record numbers in the file (the row a spreadsheet shows them on), so the
     * error report names the right row even where blank lines were skipped. A quoted value spanning several
     * lines is still one record.
     */
    public function chunks(int $size): Generator
    {
        $chunk = [];
        $headerSkipped = false;

        // By the trimmed header: each row is cut down (or padded) to its columns. Blank lines (empty, or nothing
        // but separators and spaces, as Excel leaves them) are skipped, so the first record left is the header row.
        foreach ($this->makeReader()->getRecords($this->header()) as $offset => $record) {
            if (static::isBlank($record)) {
                continue;
            }

            if (! $headerSkipped) {
                $headerSkipped = true;

                continue;
            }

            $chunk[$offset + 1] = array_map(static::withoutFormulaGuard(...), $record);

            if (count($chunk) >= $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    protected static function isBlank(array $record): bool
    {
        foreach ($record as $value) {
            if (trim((string) $value, " \t\r\n\u{FEFF}") !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The apostrophe an export (or an error report) put in front of a formula-like value is taken off again,
     * so an exported file imports back as it was: "'=SUM(A1)" is "=SUM(A1)" again. Only where the export would
     * have put it: "'-5" or "'abc" are values of their own.
     */
    protected static function withoutFormulaGuard(mixed $value): mixed
    {
        if (! is_string($value) || ! str_starts_with($value, "'")) {
            return $value;
        }

        $unguarded = substr($value, 1);

        return CsvFormulaGuard::sanitize($unguarded) === $value ? $unguarded : $value;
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
                $cut = static::incompleteTailLength($block);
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

    /**
     * The first line that isn't blank: the one the delimiter is told from.
     */
    protected function headerLine(): string
    {
        $stream = fopen($this->path, 'r');

        try {
            while (($line = fgets($stream)) !== false) {
                if (trim($line, " \t\r\n\u{FEFF}") !== '') {
                    return $line;
                }
            }

            return '';
        } finally {
            fclose($stream);
        }
    }
}
