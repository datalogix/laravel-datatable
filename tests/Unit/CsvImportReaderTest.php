<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Readers\CsvImportReader;
use Datalogix\DataTable\Support\CsvDialect;
use League\Csv\SyntaxError;
use PHPUnit\Framework\TestCase;

class CsvImportReaderTest extends TestCase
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
     * The chunks as plain lists: the reader keys each row by its line in the file.
     */
    protected function chunks(CsvImportReader $reader, int $size): array
    {
        return array_map('array_values', iterator_to_array($reader->chunks($size), false));
    }

    protected function makeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv-import-');
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    public function test_header_returns_the_column_names(): void
    {
        $path = $this->makeCsv("Name,Slug\nHello,hello\n");

        $reader = new CsvImportReader($path);

        $this->assertSame(['Name', 'Slug'], $reader->header());
    }

    public function test_chunks_yields_no_trailing_partial_chunk_on_an_exact_multiple(): void
    {
        $path = $this->makeCsv("Name\nA\nB\nC\nD\n");

        $reader = new CsvImportReader($path);

        $chunks = $this->chunks($reader, 2);

        $this->assertCount(2, $chunks);
        $this->assertCount(2, $chunks[0]);
        $this->assertCount(2, $chunks[1]);
    }

    public function test_chunks_yields_a_trailing_partial_chunk_when_there_is_a_remainder(): void
    {
        $path = $this->makeCsv("Name\nA\nB\nC\n");

        $reader = new CsvImportReader($path);

        $chunks = $this->chunks($reader, 2);

        $this->assertCount(2, $chunks);
        $this->assertCount(2, $chunks[0]);
        $this->assertCount(1, $chunks[1]);
    }

    public function test_a_header_only_file_yields_zero_chunks(): void
    {
        $path = $this->makeCsv("Name\n");

        $reader = new CsvImportReader($path);

        $chunks = $this->chunks($reader, 10);

        $this->assertCount(0, $chunks);
    }

    public function test_header_alone_does_not_throw_for_duplicate_column_names(): void
    {
        // Empirically, league/csv's Reader::getHeader() does not validate
        // uniqueness by itself - it only surfaces the raw header row. The
        // SyntaxError is only raised once getRecords() tries to combine that
        // header with each row (see the chunks() test below).
        $path = $this->makeCsv("Name,Name\nA,B\n");

        $reader = new CsvImportReader($path);

        $this->assertSame(['Name', 'Name'], $reader->header());
    }

    public function test_duplicate_header_names_throw_a_syntax_error_when_reading_chunks(): void
    {
        $path = $this->makeCsv("Name,Name\nA,B\n");

        $reader = new CsvImportReader($path);

        $this->expectException(SyntaxError::class);

        $this->chunks($reader, 10);
    }

    public function test_a_semicolon_separated_file_saved_by_excel_is_split_into_its_columns(): void
    {
        $reader = new CsvImportReader($this->makeCsv(CsvDialect::BOM."Título;Slug\nOlá;ola\n"));

        $this->assertSame(['Título', 'Slug'], $reader->header());
        $this->assertSame([['Título' => 'Olá', 'Slug' => 'ola']], $this->chunks($reader, 10)[0]);
    }

    public function test_a_windows_1252_file_is_converted_to_utf8(): void
    {
        $reader = new CsvImportReader($this->makeCsv("T\xEDtulo,Pre\xE7o\nOl\xE1,\x80 10\n"));

        $this->assertSame(['Título', 'Preço'], $reader->header());
        $this->assertSame(['Título' => 'Olá', 'Preço' => '€ 10'], $this->chunks($reader, 10)[0][0]);
    }

    public function test_a_utf8_file_is_read_as_is(): void
    {
        $reader = new CsvImportReader($this->makeCsv("Título,Preço\nOlá,€ 10\n"));

        $this->assertSame(['Título' => 'Olá', 'Preço' => '€ 10'], $this->chunks($reader, 10)[0][0]);
    }

    public function test_a_character_split_between_two_read_blocks_is_still_read_as_utf8(): void
    {
        // The header line is 6 bytes ("Title\n"); the value line puts the 64 KiB mark after each of the
        // character's bytes but its last, so every way of cutting it is tried.
        foreach (['é', '€', '😀'] as $character) {
            foreach (range(1, strlen($character) - 1) as $bytesBefore) {
                $padding = str_repeat('a', 65536 - 6 - $bytesBefore);
                $reader = new CsvImportReader($this->makeCsv("Title\n{$padding}{$character}\n"));

                $this->assertSame($padding.$character, $this->chunks($reader, 10)[0][0]['Title'], "{$character} / {$bytesBefore}");
            }
        }
    }

    public function test_a_windows_1252_byte_far_into_a_big_file_is_still_noticed(): void
    {
        $padding = str_repeat('a', 200000);
        $reader = new CsvImportReader($this->makeCsv("Title\n{$padding}\nOl\xE1\n"));

        $this->assertSame('Olá', $this->chunks($reader, 10)[0][1]['Title']);
    }

    public function test_a_file_ending_in_the_middle_of_a_character_is_not_utf8(): void
    {
        $reader = new CsvImportReader($this->makeCsv("Title\nab\xC3"));

        $this->assertSame('abÃ', $this->chunks($reader, 10)[0][0]['Title']);
    }

    public function test_the_empty_cells_excel_leaves_at_the_end_of_the_header_are_dropped(): void
    {
        $reader = new CsvImportReader($this->makeCsv("name;email;;\nAda;ada@example.com;;\n"));

        $this->assertSame(['name', 'email'], $reader->header());
        $this->assertSame([['name' => 'Ada', 'email' => 'ada@example.com']], $this->chunks($reader, 10)[0]);
    }

    public function test_the_apostrophe_an_export_put_before_a_formula_is_taken_off_again(): void
    {
        $reader = new CsvImportReader($this->makeCsv("note,other\n'=SUM(A1),'plain\n"));

        $this->assertSame([['note' => '=SUM(A1)', 'other' => "'plain"]], $this->chunks($reader, 10)[0]);

        // Only the apostrophe an export would have put there: one before a number or plain text is the value's own.
        $reader = new CsvImportReader($this->makeCsv("a,b,c\n'-5,'+5511999999999,'@x\n"));

        $this->assertSame([['a' => "'-5", 'b' => "'+5511999999999", 'c' => '@x']], $this->chunks($reader, 10)[0]);
    }

    public function test_an_empty_file_has_no_header(): void
    {
        $this->expectException(SyntaxError::class);

        (new CsvImportReader($this->makeCsv('')))->header();
    }

    public function test_blank_lines_before_the_header_are_skipped_and_rows_are_keyed_by_their_line(): void
    {
        $reader = new CsvImportReader($this->makeCsv("\n\nname;email\nAda;ada@example.com\n\nBob;bob@example.com\n"));

        $this->assertSame(['name', 'email'], $reader->header());
        $this->assertSame([4 => ['name' => 'Ada', 'email' => 'ada@example.com'], 6 => ['name' => 'Bob', 'email' => 'bob@example.com']], iterator_to_array($reader->chunks(10), false)[0]);
    }

    public function test_an_exported_header_that_looks_like_a_formula_comes_back_as_it_was(): void
    {
        $reader = new CsvImportReader($this->makeCsv("'-Discount,'=Total,'abc\n5,10,x\n"));

        $this->assertSame(['-Discount', '=Total', "'abc"], $reader->header());
        $this->assertSame([['-Discount' => '5', '=Total' => '10', "'abc" => 'x']], $this->chunks($reader, 10)[0]);
    }

    public function test_separator_only_lines_are_skipped(): void
    {
        // As Excel leaves them where cells were cleared, before the header and between or after the rows.
        $reader = new CsvImportReader($this->makeCsv("  \n;;\nname;email\nAda;ada@example.com\n;\n   \nBob;bob@example.com\n;;\n"));

        $this->assertSame(['name', 'email'], $reader->header());
        $this->assertSame(
            [4 => ['name' => 'Ada', 'email' => 'ada@example.com'], 7 => ['name' => 'Bob', 'email' => 'bob@example.com']],
            iterator_to_array($reader->chunks(10), false)[0],
        );
    }

    public function test_a_quoted_value_spanning_lines_keeps_the_next_row_number(): void
    {
        $reader = new CsvImportReader($this->makeCsv("name,note\nAda,\"first\nsecond\"\nBob,x\n"));

        $this->assertSame(
            [2 => ['name' => 'Ada', 'note' => "first\nsecond"], 3 => ['name' => 'Bob', 'note' => 'x']],
            iterator_to_array($reader->chunks(10), false)[0],
        );
    }
}
