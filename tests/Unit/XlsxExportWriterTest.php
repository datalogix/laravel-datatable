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
}
