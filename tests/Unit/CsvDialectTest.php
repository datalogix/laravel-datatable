<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use NumberFormatter;

class CsvDialectTest extends TestCase
{
    public function test_the_export_delimiter_follows_the_locale_like_excel_does(): void
    {
        app()->setLocale('en');
        $this->assertSame(',', CsvDialect::exportDelimiter());

        app()->setLocale('pt_BR');
        $this->assertSame(';', CsvDialect::exportDelimiter());

        app()->setLocale('de');
        $this->assertSame(';', CsvDialect::exportDelimiter());
    }

    public function test_a_configured_export_delimiter_wins_over_the_locale(): void
    {
        app()->setLocale('pt_BR');
        config(['datatable.export.csv.delimiter' => '|']);

        $this->assertSame('|', CsvDialect::exportDelimiter());
    }

    public function test_the_export_delimiter_falls_back_to_a_comma_without_intl(): void
    {
        app()->setLocale('pt_BR');
        OverrideFlags::$unavailableClasses = [NumberFormatter::class];

        try {
            $this->assertSame(',', CsvDialect::exportDelimiter());
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }

    public function test_the_bom_is_on_by_default_and_can_be_turned_off(): void
    {
        $this->assertTrue(CsvDialect::exportBom());

        config(['datatable.export.csv.bom' => false]);

        $this->assertFalse(CsvDialect::exportBom());
    }

    public function test_the_delimiter_is_detected_from_the_header_line(): void
    {
        $this->assertSame(',', CsvDialect::detectDelimiter("title,slug\n"));
        $this->assertSame(';', CsvDialect::detectDelimiter("title;slug;body\n"));
        $this->assertSame("\t", CsvDialect::detectDelimiter("title\tslug\n"));
        $this->assertSame('|', CsvDialect::detectDelimiter("title|slug\n"));
    }

    public function test_delimiters_inside_quotes_do_not_count(): void
    {
        $this->assertSame(';', CsvDialect::detectDelimiter('"Name, full";"Price, BRL"'."\n"));
    }

    public function test_a_single_column_header_falls_back_to_a_comma(): void
    {
        $this->assertSame(',', CsvDialect::detectDelimiter("title\n"));
        $this->assertSame(',', CsvDialect::detectDelimiter(''));
    }

    public function test_a_picked_separator_is_used_only_when_it_is_one_that_can_be_picked(): void
    {
        app()->setLocale('en');

        $this->assertSame(';', CsvDialect::exportDelimiter(';'));
        $this->assertSame(',', CsvDialect::exportDelimiter(','));
        $this->assertSame(',', CsvDialect::exportDelimiter('|'));
        $this->assertSame(',', CsvDialect::exportDelimiter(''));
    }

    public function test_a_decimal_comma_after_thousands_points_is_read_as_a_number(): void
    {
        app()->setLocale('en');

        $this->assertSame('1234.56', CsvDialect::normalizeDecimal('1.234,56'));
        $this->assertSame('-1234567.5', CsvDialect::normalizeDecimal(' -1.234.567,5 '));
        // Not grouped by three: not a number this reads, left for validation.
        $this->assertSame('12.34,5', CsvDialect::normalizeDecimal('12.34,5'));
        $this->assertSame('1.234', CsvDialect::normalizeDecimal('1.234'));
    }

    public function test_normalize_decimal_leaves_a_non_string_alone(): void
    {
        $this->assertSame(12, CsvDialect::normalizeDecimal(12));
        $this->assertNull(CsvDialect::normalizeDecimal(null));
    }
}
