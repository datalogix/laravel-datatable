<?php

namespace Datalogix\DataTable\Tests\Unit;

use Closure;
use Datalogix\DataTable\Import\Readers\XlsxImportReader;
use DateInterval;
use DateTimeImmutable;
use ErrorException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxImportReaderTest extends TestCase
{
    protected array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        $this->files = [];

        parent::tearDown();
    }

    /**
     * The chunks as plain lists: the reader keys each row by its number in the sheet.
     */
    protected function chunks(XlsxImportReader $reader, int $size): array
    {
        return array_map('array_values', iterator_to_array($reader->chunks($size), false));
    }

    protected function makeXlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-import-').'.xlsx';
        $this->files[] = $path;

        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow($row instanceof Row ? $row : Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    public function test_header_returns_the_first_row_values(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Slug'],
            ['Hello', 'hello'],
        ]);

        $reader = new XlsxImportReader($path);

        $this->assertSame(['Name', 'Slug'], $reader->header());
    }

    public function test_header_returns_duplicate_names_for_the_import_to_refuse_under_the_file_field(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Name'],
            ['A', 'B'],
        ]);

        $this->assertSame(['Name', 'Name'], (new XlsxImportReader($path))->header());
    }

    public function test_the_empty_cells_excel_leaves_at_the_end_of_the_header_are_dropped(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Email', '', ''],
            ['Ada', 'ada@example.com', 'x', ''],
        ]);

        $reader = new XlsxImportReader($path);

        $this->assertSame(['Name', 'Email'], $reader->header());
        $this->assertSame([['Name' => 'Ada', 'Email' => 'ada@example.com']], $this->chunks($reader, 10)[0]);
    }

    public function test_chunks_right_pads_a_row_with_fewer_cells_than_the_header(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Slug', 'IsAdmin'],
            ['Hello'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = $this->chunks($reader, 10);

        $this->assertCount(1, $chunks);
        $this->assertSame([
            'Name' => 'Hello',
            'Slug' => null,
            'IsAdmin' => null,
        ], $chunks[0][0]);
    }

    public function test_chunks_truncates_a_row_with_more_cells_than_the_header(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Slug'],
            ['Hello', 'hello', 'extra-value'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = $this->chunks($reader, 10);

        $this->assertCount(1, $chunks);
        $this->assertSame([
            'Name' => 'Hello',
            'Slug' => 'hello',
        ], $chunks[0][0]);
    }

    public function test_a_header_only_file_yields_zero_chunks(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Slug'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = $this->chunks($reader, 10);

        $this->assertCount(0, $chunks);
    }

    public function test_chunks_yields_no_trailing_partial_chunk_on_an_exact_multiple(): void
    {
        $path = $this->makeXlsx([
            ['Name'],
            ['A'],
            ['B'],
            ['C'],
            ['D'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = $this->chunks($reader, 2);

        $this->assertCount(2, $chunks);
        $this->assertCount(2, $chunks[0]);
        $this->assertCount(2, $chunks[1]);
    }

    public function test_chunks_yields_a_trailing_partial_chunk_when_there_is_a_remainder(): void
    {
        $path = $this->makeXlsx([
            ['Name'],
            ['A'],
            ['B'],
            ['C'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = $this->chunks($reader, 2);

        $this->assertCount(2, $chunks);
        $this->assertCount(2, $chunks[0]);
        $this->assertCount(1, $chunks[1]);
    }

    public function test_date_and_time_cells_come_back_as_plain_strings_like_a_csv(): void
    {
        $date = self::formatted('dd/mm/yyyy');
        $dateTime = self::formatted('dd/mm/yyyy hh:mm');

        $reader = new XlsxImportReader($this->makeXlsx([
            ['Title', 'Published', 'Updated', 'Duration'],
            new Row([
                Cell::fromValue('Hello'),
                Cell::fromValue(new DateTimeImmutable('2026-01-02'), $date),
                Cell::fromValue(new DateTimeImmutable('2026-01-02 13:45:10'), $dateTime),
                Cell::fromValue(new DateInterval('PT1H30M'), self::formatted('[hh]:mm:ss')),
            ]),
        ]));

        $this->assertSame(
            ['Title' => 'Hello', 'Published' => '2026-01-02', 'Updated' => '2026-01-02 13:45:10', 'Duration' => '01:30:00'],
            $this->chunks($reader, 10)[0][0],
        );
    }

    public function test_a_date_in_the_header_is_read_as_its_text(): void
    {
        $path = $this->makeXlsx([
            new Row([Cell::fromValue('Name'), Cell::fromValue(new DateTimeImmutable('2026-01-01'), self::formatted('dd/mm/yyyy'))]),
            ['Ada', 10],
        ]);

        $this->assertSame(['Name', '2026-01-01'], (new XlsxImportReader($path))->header());
    }

    public function test_sheets_that_go_on_with_the_same_header_are_read_and_others_end_the_import(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-import-').'.xlsx';
        $this->files[] = $path;

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Name']));
        $writer->addRow(Row::fromValues(['A']));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(['Name']));
        $writer->addRow(Row::fromValues(['B']));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(['Notes']));
        $writer->addRow(Row::fromValues(['not a row']));
        $writer->close();

        $rows = array_merge(...$this->chunks(new XlsxImportReader($path), 10));

        $this->assertSame([['Name' => 'A'], ['Name' => 'B']], $rows);
    }

    public function test_rows_are_keyed_by_their_number_in_the_sheet(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-import-').'.xlsx';
        $this->files[] = $path;

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Name']));
        $writer->addRow(Row::fromValues(['ann']));
        $writer->addRow(Row::fromValues(['bob']));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->getCurrentSheet()->setName('More');
        $writer->addRow(Row::fromValues(['Name']));
        $writer->addRow(Row::fromValues(['cid']));
        $writer->close();

        $chunk = iterator_to_array((new XlsxImportReader($path))->chunks(10), false)[0];

        $this->assertSame([2, 3, 'More!2'], array_keys($chunk));
    }

    public function test_rows_after_blank_rows_keep_their_number_in_the_sheet(): void
    {
        $path = $this->makeXlsx([
            [],
            ['Name'],
            ['ann'],
            [],
            [],
            ['bob'],
        ]);

        $reader = new XlsxImportReader($path);
        $chunk = iterator_to_array($reader->chunks(10), false)[0];

        $this->assertSame(['Name'], $reader->header());
        $this->assertSame([3 => ['Name' => 'ann'], 6 => ['Name' => 'bob']], $chunk);
    }

    public function test_number_and_boolean_cells_come_back_as_the_strings_a_csv_has(): void
    {
        $reader = new XlsxImportReader($this->makeXlsx([
            ['Code', 'Price', 'Active', 'Empty'],
            [7, 12.5, true, null],
        ]));

        $this->assertSame(['Code' => '7', 'Price' => '12.5', 'Active' => '1', 'Empty' => null], $this->chunks($reader, 10)[0][0]);
    }

    public function test_an_empty_cell_between_others_comes_back_empty_and_the_ones_ending_the_row_as_null(): void
    {
        // As in a CSV: "a,,c" has an empty middle field, and a row that ends early has nothing for the rest. On
        // openspout 4 and 5 alike, though 5 fills every row up to the sheet's width.
        $reader = new XlsxImportReader($this->makeXlsx([
            ['Name', 'Slug', 'Code', 'Notes'],
            ['Hello', null, 7, null],
        ]));

        $this->assertSame(['Name' => 'Hello', 'Slug' => '', 'Code' => '7', 'Notes' => null], $this->chunks($reader, 10)[0][0]);
    }

    public function test_a_time_cell_comes_back_as_its_time(): void
    {
        $reader = new XlsxImportReader($this->makeXlsx([
            ['Title', 'Starts'],
            new Row([Cell::fromValue('Hello'), Cell::fromValue(new DateTimeImmutable('1899-12-30 08:30:00'), self::formatted('hh:mm'))]),
        ]));

        $this->assertSame(['Title' => 'Hello', 'Starts' => '08:30:00'], $this->chunks($reader, 10)[0][0]);
    }

    public function test_a_negative_duration_keeps_its_sign(): void
    {
        $reader = new XlsxImportReader($this->makeXlsx([
            ['Title', 'Delay'],
            new Row([Cell::fromValue('Hello'), Cell::fromValue(-0.0625, self::formatted('[hh]:mm:ss'))]),
        ]));

        $this->assertSame(['Title' => 'Hello', 'Delay' => '-01:30:00'], $this->chunks($reader, 10)[0][0]);
    }

    public function test_a_blank_first_sheet_is_skipped_for_the_header(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-import-').'.xlsx';
        $this->files[] = $path;

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(['Name']));
        $writer->addRow(Row::fromValues(['Ada']));
        $writer->close();

        $reader = new XlsxImportReader($path);

        $this->assertSame(['Name'], $reader->header());
        $this->assertSame([['Name' => 'Ada']], $this->chunks($reader, 10)[0]);
    }

    public function test_an_error_cell_comes_back_as_its_text(): void
    {
        $path = $this->withSheetXml('<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c><c r="B1" t="inlineStr"><is><t>Total</t></is></c></row>'
            .'<row r="2"><c r="A2" t="inlineStr"><is><t>Ada</t></is></c><c r="B2" t="e"><v>#N/A</v></c></row>');

        $this->assertSame([['Name' => 'Ada', 'Total' => '#N/A']], $this->chunks(new XlsxImportReader($path), 10)[0]);
    }

    public function test_a_cell_libxml_cannot_parse_fails_as_an_unreadable_file(): void
    {
        // Past libxml's limit for one text node (10,000,000 bytes without XML_PARSE_HUGE): read lazily, the row
        // only fails once openspout expands its cell.
        $path = $this->withSheetXml('<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c></row>'
            .'<row r="2"><c r="A2" t="inlineStr"><is><t>'.str_repeat('a', 10_000_001).'</t></is></c></row>');

        $previous = libxml_use_internal_errors(false);
        // As in a Laravel app, where the warning XMLReader::expand() gives is thrown as an ErrorException.
        set_error_handler(static fn (int $level, string $message): never => throw new ErrorException($message, 0, $level));

        try {
            $this->chunks(new XlsxImportReader($path), 10);
            $this->fail('The unreadable cell was read.');
        } catch (IOException $exception) {
            $this->assertStringStartsWith('The XLSX file could not be read: ', $exception->getMessage());
            $this->assertFalse(libxml_use_internal_errors($previous), 'The libxml setting was not restored.');
        } finally {
            restore_error_handler();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * A one-sheet file whose sheet data is $rowsXml, written by hand: openspout writes neither error cells nor
     * malformed ones.
     */
    protected function withSheetXml(string $rowsXml): string
    {
        $path = $this->makeXlsx([['placeholder']]);

        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rowsXml.'</sheetData></worksheet>',
        );
        $zip->close();

        return $path;
    }

    /**
     * A cell style with a number format: openspout 5's Style is immutable (withFormat()), 4's is set in place.
     */
    protected static function formatted(string $format): Style
    {
        return method_exists(Style::class, 'withFormat') ? (new Style)->withFormat($format) : (new Style)->setFormat($format);
    }

    public function test_reading_xml_rethrows_an_openspout_exception_as_it_is(): void
    {
        $exception = new IOException('The sheet is gone.');

        try {
            XlsxImportReaderProbe::probeReadingXml(fn () => throw $exception);
            $this->fail('The exception was swallowed.');
        } catch (IOException $thrown) {
            $this->assertSame($exception, $thrown);
        }
    }
}

class XlsxImportReaderProbe extends XlsxImportReader
{
    public static function probeReadingXml(Closure $read): mixed
    {
        return static::readingXml($read);
    }
}
