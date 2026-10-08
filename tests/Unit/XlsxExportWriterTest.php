<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\Writers\XlsxExportWriter;
use Datalogix\DataTable\Tests\TestCase;
use OpenSpout\Reader\XLSX\Reader;

class XlsxExportWriterTest extends TestCase
{
    protected array $tempFiles = [];

    protected function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-export-test-');
        $this->tempFiles[] = $path;

        return $path;
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        $this->tempFiles = [];

        parent::tearDown();
    }

    protected function readRows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);

        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }

        $reader->close();

        return $rows;
    }

    public function test_writing_before_open_is_a_safe_no_op(): void
    {
        // Regression test for the fix: the $writer property is now nullable and every
        // write method uses the nullsafe operator, so calling writeHeader()/writeRow()/
        // close() before open() must not fatal-error.
        $writer = new XlsxExportWriter($path = $this->tempFile());

        $writer->writeHeader(['Name', 'Age']);
        $writer->writeRow(['Alice', '30']);
        $writer->close();

        $this->assertSame(0, filesize($path));
    }

    public function test_it_writes_a_header_and_rows_that_round_trip_through_a_real_file(): void
    {
        $path = $this->tempFile();
        $writer = new XlsxExportWriter($path);

        $writer->open();
        $writer->writeHeader(['Name', 'Age']);
        $writer->writeRow(['Alice', '30']);
        $writer->writeRow(['Bob', '25']);
        $writer->close();

        $rows = $this->readRows($path);

        $this->assertSame(['Name', 'Age'], $rows[0]);
        $this->assertSame(['Alice', '30'], $rows[1]);
        $this->assertSame(['Bob', '25'], $rows[2]);
    }

    public function test_close_after_open_without_any_rows_still_produces_a_valid_file(): void
    {
        $path = $this->tempFile();
        $writer = new XlsxExportWriter($path);

        $writer->open();
        $writer->close();

        $this->assertFileExists($path);
        $this->assertSame([], $this->readRows($path));
    }

    public function test_a_string_starting_with_an_equals_sign_is_written_as_text_not_as_a_formula(): void
    {
        $path = $this->tempFile();
        $writer = new XlsxExportWriter($path);

        $writer->open();
        $writer->writeHeader(['=Name', 'Total']);
        $writer->writeRow(['=HYPERLINK("http://evil","click")', 12.5]);
        $writer->close();

        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertSame(['=Name', 'Total'], $this->readRows($path)[0]);
        $this->assertSame(['=HYPERLINK("http://evil","click")', 12.5], $this->readRows($path)[1]);
    }

    public function test_a_cell_longer_than_excel_holds_is_cut_to_its_limit_instead_of_failing_the_export(): void
    {
        $path = $this->tempFile();
        $writer = new XlsxExportWriter($path);

        $writer->open();
        $writer->writeRow([str_repeat('a', XlsxExportWriter::MAX_CELL_LENGTH + 10)]);
        $writer->close();

        $this->assertSame(XlsxExportWriter::MAX_CELL_LENGTH, mb_strlen($this->readRows($path)[0][0]));
    }

    public function test_a_full_sheet_goes_on_in_a_new_one_that_starts_with_the_header_again(): void
    {
        $path = $this->tempFile();
        $writer = new SmallSheetXlsxExportWriter($path);

        $writer->open();
        $writer->writeHeader(['Name']);

        foreach (['A', 'B', 'C', 'D'] as $name) {
            $writer->writeRow([$name]);
        }

        $writer->close();

        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[] = array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator(), false));
        }

        $reader->close();

        $this->assertSame([[['Name'], ['A'], ['B']], [['Name'], ['C'], ['D']]], $sheets);
    }
}

class SmallSheetXlsxExportWriter extends XlsxExportWriter
{
    public const MAX_SHEET_ROWS = 3;
}
