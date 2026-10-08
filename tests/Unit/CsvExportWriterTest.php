<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\TestCase;
use League\Csv\Reader;

class CsvExportWriterTest extends TestCase
{
    protected array $tempFiles = [];

    protected function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv-export-test-');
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

    public function test_writing_before_open_is_a_safe_no_op(): void
    {
        $writer = new CsvExportWriter($path = $this->tempFile());

        // No open() call: writeHeader()/writeRow()/close() must not throw.
        $writer->writeHeader(['Name', 'Age']);
        $writer->writeRow(['Alice', '30']);
        $writer->close();

        $this->assertSame(0, filesize($path));
    }

    public function test_it_writes_a_header_and_rows_that_round_trip_through_a_real_file(): void
    {
        $path = $this->tempFile();
        $writer = new CsvExportWriter($path);

        $writer->open();
        $writer->writeHeader(['Name', 'Age']);
        $writer->writeRow(['Alice', '30']);
        $writer->writeRow(['Bob', '25']);
        $writer->close();

        $reader = Reader::from($path, 'r');
        $rows = iterator_to_array($reader, false);

        $this->assertSame(['Name', 'Age'], $rows[0]);
        $this->assertSame(['Alice', '30'], $rows[1]);
        $this->assertSame(['Bob', '25'], $rows[2]);
    }

    public function test_it_writes_to_the_php_output_stream_destination(): void
    {
        $writer = new CsvExportWriter('php://output');

        ob_start();
        $writer->open();
        $writer->writeHeader(['Name', 'Age']);
        $writer->writeRow(['Alice', '30']);
        $writer->close();
        $content = ob_get_clean();

        $this->assertStringContainsString('Name,Age', $content);
        $this->assertStringContainsString('Alice,30', $content);
        $this->assertSame(CsvDialect::BOM."Name,Age\nAlice,30\n", $content);
    }

    public function test_it_writes_with_the_delimiter_of_the_locale_so_excel_splits_the_columns(): void
    {
        app()->setLocale('pt_BR');

        $writer = new CsvExportWriter($path = $this->tempFile());
        $writer->open();
        $writer->writeHeader(['Título', 'Preço']);
        $writer->writeRow(['Olá', '10,50']);
        $writer->close();

        $this->assertSame(CsvDialect::BOM."Título;Preço\nOlá;10,50\n", file_get_contents($path));
    }

    public function test_the_bom_can_be_turned_off(): void
    {
        config(['datatable.export.csv.bom' => false]);

        $writer = new CsvExportWriter($path = $this->tempFile());
        $writer->open();
        $writer->writeHeader(['Name']);
        $writer->close();

        $this->assertSame("Name\n", file_get_contents($path));
    }

    public function test_it_guards_formula_like_headings_and_cells_but_not_numbers(): void
    {
        $path = $this->tempFile();
        $writer = new CsvExportWriter($path);

        $writer->open();
        $writer->writeHeader(['=Name', 'Total']);
        $writer->writeRow(['=HYPERLINK("http://evil")', -12.5]);
        $writer->close();

        $rows = iterator_to_array(Reader::from($path, 'r'), false);

        $this->assertSame(["'=Name", 'Total'], $rows[0]);
        $this->assertSame(["'=HYPERLINK(\"http://evil\")", '-12.5'], $rows[1]);
    }

    public function test_numbers_are_written_with_a_decimal_comma_where_fields_are_split_by_a_semicolon(): void
    {
        $writer = new CsvExportWriter($path = $this->tempFile(), ';');
        $writer->open();
        $writer->writeHeader(['Price', 'Stock']);
        $writer->writeRow([-1234.5, 7]);
        $writer->close();

        $this->assertSame(CsvDialect::BOM."Price;Stock\n-1234,5;7\n", file_get_contents($path));

        $writer = new CsvExportWriter($path, ',');
        $writer->open();
        $writer->writeRow([1234.5]);
        $writer->close();

        $this->assertSame(CsvDialect::BOM."1234.5\n", file_get_contents($path));
    }
}
