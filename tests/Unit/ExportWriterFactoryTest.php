<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Export\Writers\XlsxExportWriter;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use InvalidArgumentException;
use League\Csv\Writer as CsvWriter;
use LogicException;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\TestCase;

class ExportWriterFactoryTest extends TestCase
{
    public function test_make_is_case_insensitive_for_csv(): void
    {
        foreach (['csv', 'CSV', 'Csv'] as $format) {
            $this->assertInstanceOf(CsvExportWriter::class, ExportWriterFactory::make($format, sys_get_temp_dir().'/x.csv'));
        }
    }

    public function test_make_is_case_insensitive_for_xlsx(): void
    {
        foreach (['xlsx', 'XLSX', 'Xlsx'] as $format) {
            $this->assertInstanceOf(XlsxExportWriter::class, ExportWriterFactory::make($format, sys_get_temp_dir().'/x.xlsx'));
        }
    }

    public function test_make_throws_for_an_unsupported_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported export format [pdf]. Supported formats: csv, xlsx.');

        ExportWriterFactory::make('pdf', sys_get_temp_dir().'/x.pdf');
    }

    public function test_assert_supported_does_not_throw_for_known_formats_in_this_environment(): void
    {
        ExportWriterFactory::assertSupported('csv');
        ExportWriterFactory::assertSupported('CSV');
        ExportWriterFactory::assertSupported('xlsx');
        ExportWriterFactory::assertSupported('XLSX');

        $this->addToAssertionCount(4);
    }

    public function test_assert_supported_throws_for_an_unsupported_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported export format [pdf]. Supported formats: csv, xlsx.');

        ExportWriterFactory::assertSupported('pdf');
    }

    public function test_supported_formats_returns_csv_and_xlsx_in_this_environment(): void
    {
        $this->assertSame(['csv', 'xlsx'], ExportWriterFactory::supportedFormats());
    }

    public function test_assert_any_supported_does_not_throw_when_at_least_one_package_is_installed(): void
    {
        ExportWriterFactory::assertAnySupported();

        $this->addToAssertionCount(1);
    }

    public function test_assert_any_supported_throws_when_no_package_is_installed(): void
    {
        // Both league/csv and openspout/openspout are require-dev packages that are
        // always actually installed while running this suite, so this branch can't be
        // reached by uninstalling anything - fake both being unavailable instead, via
        // the namespaced class_exists() override in tests/Support/.
        OverrideFlags::$unavailableClasses = [CsvWriter::class, XlsxWriter::class];

        try {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('Exporting DataTable data requires at least one of the following packages: [league/csv] (CSV) or [openspout/openspout] (XLSX).');

            ExportWriterFactory::assertAnySupported();
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }

    public function test_supported_formats_reflects_partial_package_availability(): void
    {
        OverrideFlags::$unavailableClasses = [XlsxWriter::class];

        try {
            $this->assertSame(['csv'], ExportWriterFactory::supportedFormats());
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }

        OverrideFlags::$unavailableClasses = [CsvWriter::class];

        try {
            $this->assertSame(['xlsx'], ExportWriterFactory::supportedFormats());
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }
}
