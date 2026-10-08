<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportErrorReportWriter;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\TestCase;
use DateTimeImmutable;
use Illuminate\Support\HtmlString;
use League\Csv\Reader;

class ImportErrorReportWriterTest extends TestCase
{
    protected string $destination;

    protected function setUp(): void
    {
        parent::setUp();

        $this->destination = tempnam(sys_get_temp_dir(), 'import-error-report-');
        unlink($this->destination);
    }

    protected function tearDown(): void
    {
        if (file_exists($this->destination)) {
            unlink($this->destination);
        }

        parent::tearDown();
    }

    public function test_assert_supported_does_not_throw_when_league_csv_is_installed(): void
    {
        ImportErrorReportWriter::assertSupported();

        $this->addToAssertionCount(1);
    }

    public function test_it_has_not_written_anything_before_the_first_error(): void
    {
        new ImportErrorReportWriter($this->destination, ['Name']);

        $this->assertFileDoesNotExist($this->destination);
    }

    public function test_the_first_write_error_call_lazily_opens_the_writer_and_writes_the_header_row(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Name', 'Slug']);

        $writer->writeError(new ImportRowError(2, ['Name' => 'Hello', 'Slug' => 'hello'], ['Some error.']));
        $writer->close();

        $reader = Reader::from($this->destination, 'r');
        $reader->setHeaderOffset(0);

        $this->assertSame(['row', 'errors', 'Name', 'Slug'], $reader->getHeader());

        $records = array_values(iterator_to_array($reader->getRecords()));
        $this->assertCount(1, $records);
        $this->assertSame([
            'row' => '2',
            'errors' => 'Some error.',
            'Name' => 'Hello',
            'Slug' => 'hello',
        ], $records[0]);
    }

    public function test_a_second_write_error_call_does_not_repeat_the_header_row(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Name']);

        $writer->writeError(new ImportRowError(2, ['Name' => 'First'], ['Error one.']));
        $writer->writeError(new ImportRowError(3, ['Name' => 'Second'], ['Error two.']));
        $writer->close();

        $contents = file_get_contents($this->destination);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $contents), fn ($line) => $line !== ''));

        // One header line + two data lines, never a repeated header.
        $this->assertCount(3, $lines);
        $this->assertSame(CsvDialect::BOM.'row,errors,Name', $lines[0]);
    }

    public function test_the_report_columns_never_repeat_a_column_of_the_file(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['row', '_row', 'errors']);

        $writer->writeError(new ImportRowError(2, ['row' => 'a', '_row' => 'b', 'errors' => 'c'], ['Some error.']));
        $writer->close();

        $reader = Reader::from($this->destination, 'r');
        $reader->setHeaderOffset(0);

        $this->assertSame(['__row', '_errors', 'row', '_row', 'errors'], $reader->getHeader());
    }

    public function test_close_without_any_prior_write_error_call_is_a_safe_no_op(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Name']);

        $writer->close();

        $this->assertFileDoesNotExist($this->destination);
    }

    public function test_raw_data_values_that_look_like_csv_formulas_are_sanitized_on_write(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Name']);

        $writer->writeError(new ImportRowError(2, [
            'Name' => '=cmd|somefunction()',
        ], ['Some error.']));
        $writer->close();

        $reader = Reader::from($this->destination, 'r');
        $reader->setHeaderOffset(0);

        $records = array_values(iterator_to_array($reader->getRecords()));
        $this->assertSame("'=cmd|somefunction()", $records[0]['Name']);
    }

    public function test_missing_raw_data_columns_are_written_as_an_empty_string(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Name', 'Slug']);

        $writer->writeError(new ImportRowError(2, ['Name' => 'Hello'], ['Some error.']));
        $writer->close();

        $reader = Reader::from($this->destination, 'r');
        $reader->setHeaderOffset(0);

        $records = array_values(iterator_to_array($reader->getRecords()));
        $this->assertSame('', $records[0]['Slug']);
    }

    public function test_values_that_are_not_strings_are_written_as_text_instead_of_failing_the_report(): void
    {
        $writer = new ImportErrorReportWriter($this->destination, ['Date', 'Flag', 'Off', 'Empty', 'Count', 'List', 'Text']);

        $writer->writeError(new ImportRowError(2, [
            'Date' => new DateTimeImmutable('2026-01-02 03:04:05'),
            'Flag' => true,
            'Off' => false,
            'Empty' => null,
            'Count' => 7,
            'List' => ['a', 'b'],
            'Text' => new HtmlString('plain'),
        ], ['Broken.']));
        $writer->close();

        $rows = array_values(iterator_to_array(Reader::from($this->destination)->setHeaderOffset(0)->getRecords()));

        $this->assertSame(
            ['row' => '2', 'errors' => 'Broken.', 'Date' => '2026-01-02 03:04:05', 'Flag' => '1', 'Off' => '0', 'Empty' => '', 'Count' => '7', 'List' => '["a","b"]', 'Text' => 'plain'],
            $rows[0],
        );
    }
}
