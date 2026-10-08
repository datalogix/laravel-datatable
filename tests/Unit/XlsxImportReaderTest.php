<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Readers\XlsxImportReader;
use DateInterval;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\TestCase;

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
        $date = (new Style)->setFormat('dd/mm/yyyy');
        $dateTime = (new Style)->setFormat('dd/mm/yyyy hh:mm');

        $reader = new XlsxImportReader($this->makeXlsx([
            ['Title', 'Published', 'Updated', 'Duration'],
            new Row([
                Cell::fromValue('Hello'),
                Cell::fromValue(new DateTimeImmutable('2026-01-02'), $date),
                Cell::fromValue(new DateTimeImmutable('2026-01-02 13:45:10'), $dateTime),
                Cell::fromValue(new DateInterval('PT1H30M'), (new Style)->setFormat('[hh]:mm:ss')),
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
            new Row([Cell::fromValue('Name'), Cell::fromValue(new DateTimeImmutable('2026-01-01'), (new Style)->setFormat('dd/mm/yyyy'))]),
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

        $this->assertSame(['Code' => '7', 'Price' => '12.5', 'Active' => '1', 'Empty' => ''], $this->chunks($reader, 10)[0][0]);
    }
}
