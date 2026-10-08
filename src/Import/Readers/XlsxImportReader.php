<?php

namespace Datalogix\DataTable\Import\Readers;

use Datalogix\DataTable\Support\OptionalDependency;
use DateInterval;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class XlsxImportReader implements ImportReader
{
    public function __construct(protected string $path)
    {
        static::assertSupported();
    }

    public static function isSupported(): bool
    {
        return OptionalDependency::isAvailable(XlsxReader::class);
    }

    public static function assertSupported(): void
    {
        OptionalDependency::require(XlsxReader::class, 'openspout/openspout', 'import DataTable data from XLSX');
    }

    public function header(): array
    {
        $reader = $this->makeReader();
        $reader->open($this->path);

        try {
            $header = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    if (self::isBlank($row)) {
                        continue;
                    }

                    $header = $row->toArray();

                    break;
                }

                break;
            }

            // Duplicates are refused where the file is prepared, under the file field.
            return $this->headerOf($header);
        } finally {
            $reader->close();
        }
    }

    protected function makeReader(): XlsxReader
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        return new XlsxReader($options);
    }

    protected static function isBlank(Row $row): bool
    {
        foreach ($row->toArray() as $value) {
            if ($value !== null && $value !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Every cell as the string a CSV has for it (a number, a boolean, a date or time cell), so validation rules,
     * castUsing() and the error report see one shape whatever the file type: a "string" rule passes for 7 in both.
     */
    protected function plainValue(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            $value instanceof DateInterval => $value->format('%H:%I:%S'),
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /**
     * A header row as names: a date typed into a header cell (a month column...) as its text too.
     *
     * @param  array<int, mixed>  $cells
     * @return array<int, string>
     */
    protected function headerOf(array $cells): array
    {
        return ImportHeader::withoutTrailingBlanks(array_map(fn (mixed $cell): string => (string) $this->plainValue($cell), $cells));
    }

    /**
     * The rows of the first sheet, then of every following sheet that starts with the same header: an export
     * too big for one sheet goes on in the next one that way. A sheet with another header (notes, lookups...)
     * ends the import.
     */
    public function chunks(int $size): Generator
    {
        $reader = $this->makeReader();
        $reader->open($this->path);

        try {
            $header = null;
            $chunk = [];

            foreach ($reader->getSheetIterator() as $sheetIndex => $sheet) {
                $firstRow = true;

                // Keyed by the row's number in the sheet, so the error report names it: "5", or "Sheet2!5" on a
                // following sheet. Blank rows are skipped here: left to the reader, the rows after them would be
                // numbered as if they weren't there.
                foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                    if (self::isBlank($row)) {
                        continue;
                    }

                    $values = $row->toArray();

                    if ($firstRow) {
                        $firstRow = false;
                        $sheetHeader = $this->headerOf($values);

                        if ($header !== null && $sheetHeader !== $header) {
                            break 2;
                        }

                        $header = $sheetHeader;

                        continue;
                    }

                    $values = array_map($this->plainValue(...), array_pad(array_slice($values, 0, count($header)), count($header), null));
                    $chunk[$sheetIndex === 1 ? $rowIndex : $sheet->getName().'!'.$rowIndex] = array_combine($header, $values);

                    if (count($chunk) >= $size) {
                        yield $chunk;
                        $chunk = [];
                    }
                }
            }

            if ($chunk !== []) {
                yield $chunk;
            }
        } finally {
            $reader->close();
        }
    }
}
