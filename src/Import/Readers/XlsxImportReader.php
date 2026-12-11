<?php

namespace Datalogix\DataTable\Import\Readers;

use Closure;
use Datalogix\DataTable\Support\OpenSpoutOptions;
use Datalogix\DataTable\Support\OptionalDependency;
use DateInterval;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\SheetInterface;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

class XlsxImportReader implements ImportReader
{
    /**
     * The file, opened once for header() and the chunks() after it: opening it unzips and reads every string of
     * the workbook, the slow part of reading a big one. Closed once chunks() is done with it.
     */
    protected ?XlsxReader $reader = null;

    public function __construct(protected string $path)
    {
        static::assertSupported();
    }

    public function __destruct()
    {
        $this->close();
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
        $reader = $this->open();

        try {
            $header = [];

            // A blank sheet is passed over, as chunks() does.
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($this->rowsOf($sheet) as $row) {
                    if (static::isBlank($row)) {
                        continue;
                    }

                    $header = static::cellsOf($row);

                    break;
                }

                if ($header !== []) {
                    break;
                }
            }

            // Duplicates are refused where the file is prepared, under the file field.
            return $this->headerOf($header);
        } catch (Throwable $exception) {
            $this->close();

            throw $exception;
        }
    }

    protected function makeReader(): XlsxReader
    {
        return new XlsxReader(OpenSpoutOptions::make(Options::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]));
    }

    protected function open(): XlsxReader
    {
        if (! $this->reader instanceof XlsxReader) {
            $reader = $this->makeReader();
            $reader->open($this->path);
            $this->reader = $reader;
        }

        return $this->reader;
    }

    protected function close(): void
    {
        $this->reader?->close();
        $this->reader = null;
    }

    /**
     * The rows of $sheet, with an XML error met on the way (a cell libxml refuses to parse) thrown as the
     * OpenSpout exception the rest of the file's errors are: told apart from a bug, it reads as an unreadable file.
     */
    protected function rowsOf(SheetInterface $sheet): Generator
    {
        $rows = $sheet->getRowIterator();

        for (static::readingXml($rows->rewind(...)); static::readingXml($rows->valid(...)); static::readingXml($rows->next(...))) {
            yield $rows->key() => $rows->current();
        }
    }

    protected static function readingXml(Closure $read): mixed
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            return $read();
        } catch (OpenSpoutException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $error = libxml_get_last_error();

            throw $error === false ? $exception : new IOException('The XLSX file could not be read: '.trim($error->message), 0, $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * The values of a data row, without the empty cells it ends with: openspout 5 fills a row up to the width its
     * "spans" attribute declares, 4 doesn't. Left out, they are padded with null, as in a CSV row that ends early.
     *
     * @return array<int, mixed>
     */
    protected static function values(Row $row): array
    {
        $values = static::cellsOf($row);

        while ($values !== [] && in_array(end($values), [null, ''], true)) {
            array_pop($values);
        }

        return $values;
    }

    /**
     * The values of $row, an error cell (#N/A, #REF!...) as its text, as a CSV has it: openspout gives it as null.
     *
     * @return array<int, mixed>
     */
    protected static function cellsOf(Row $row): array
    {
        // openspout 4 hands the cells out through getCells(); 5 has them as a public property instead.
        $cells = method_exists($row, 'getCells') ? $row->getCells() : $row->cells;

        return array_map(
            static fn (Cell $cell): mixed => $cell instanceof ErrorCell ? $cell->getRawValue() : $cell->getValue(),
            $cells,
        );
    }

    protected static function isBlank(Row $row): bool
    {
        foreach (static::cellsOf($row) as $value) {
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
            // A time-only cell is a time on Excel's day zero.
            $value instanceof DateTimeInterface && $value->format('Y-m-d') === '1899-12-30' => $value->format('H:i:s'),
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            $value instanceof DateInterval => ($value->invert === 1 ? '-' : '').$value->format('%H:%I:%S'),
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
        $reader = $this->open();

        try {
            $header = null;
            $chunk = [];

            foreach ($reader->getSheetIterator() as $sheetIndex => $sheet) {
                $firstRow = true;

                // Keyed by the row's number in the sheet, so the error report names it: "5", or "Sheet2!5" on a
                // following sheet. Blank rows are skipped here: left to the reader, the rows after them would be
                // numbered as if they weren't there.
                foreach ($this->rowsOf($sheet) as $rowIndex => $row) {
                    if (static::isBlank($row)) {
                        continue;
                    }

                    if ($firstRow) {
                        $firstRow = false;
                        $sheetHeader = $this->headerOf(static::cellsOf($row));

                        if ($header !== null && $sheetHeader !== $header) {
                            break 2;
                        }

                        $header = $sheetHeader;

                        continue;
                    }

                    $values = array_map($this->plainValue(...), array_pad(array_slice(static::values($row), 0, count($header)), count($header), null));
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
            $this->close();
        }
    }
}
