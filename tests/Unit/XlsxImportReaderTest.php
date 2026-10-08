<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Readers\XlsxImportReader;
use DateInterval;
use DateTimeImmutable;
use LogicException;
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

    public function test_header_throws_a_logic_exception_when_duplicate_column_names_exist(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Name'],
            ['A', 'B'],
        ]);

        $reader = new XlsxImportReader($path);

        try {
            $reader->header();
            $this->fail('Expected a LogicException to be thrown.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('duplicate column names', $exception->getMessage());
            $this->assertStringContainsString('Name', $exception->getMessage());
        }
    }

    public function test_chunks_right_pads_a_row_with_fewer_cells_than_the_header(): void
    {
        $path = $this->makeXlsx([
            ['Name', 'Slug', 'IsAdmin'],
            ['Hello'],
        ]);

        $reader = new XlsxImportReader($path);

        $chunks = iterator_to_array($reader->chunks(10));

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

        $chunks = iterator_to_array($reader->chunks(10));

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

        $chunks = iterator_to_array($reader->chunks(10));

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

        $chunks = iterator_to_array($reader->chunks(2));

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

        $chunks = iterator_to_array($reader->chunks(2));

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
            iterator_to_array($reader->chunks(10))[0][0],
        );
    }
}
