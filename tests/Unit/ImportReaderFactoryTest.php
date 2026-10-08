<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Readers\CsvImportReader;
use Datalogix\DataTable\Import\Readers\ImportReaderFactory;
use Datalogix\DataTable\Import\Readers\XlsxImportReader;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use InvalidArgumentException;
use League\Csv\Reader as CsvReader;
use LogicException;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PHPUnit\Framework\TestCase;

class ImportReaderFactoryTest extends TestCase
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

    protected function makeCsv(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import-factory-');
        file_put_contents($path, "Name\nHello\n");
        $this->files[] = $path;

        return $path;
    }

    public function test_make_returns_a_csv_reader_for_the_csv_format(): void
    {
        $reader = ImportReaderFactory::make('csv', $this->makeCsv());

        $this->assertInstanceOf(CsvImportReader::class, $reader);
    }

    public function test_make_is_case_insensitive_and_returns_an_xlsx_reader_for_the_xlsx_format(): void
    {
        // Use a harmless nonexistent-but-unopened path: XlsxImportReader's
        // constructor only asserts the optional dependency is installed, it
        // does not open the file until header()/chunks() is called.
        $reader = ImportReaderFactory::make('XLSX', '/nonexistent.xlsx');

        $this->assertInstanceOf(XlsxImportReader::class, $reader);
    }

    public function test_make_throws_for_an_unsupported_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported import format [json]. Supported formats: csv, xlsx.');

        ImportReaderFactory::make('json', $this->makeCsv());
    }

    public function test_assert_supported_does_not_throw_for_csv_or_xlsx(): void
    {
        ImportReaderFactory::assertSupported('csv');
        ImportReaderFactory::assertSupported('XLSX');

        $this->addToAssertionCount(2);
    }

    public function test_assert_supported_throws_for_an_unsupported_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported import format [json]. Supported formats: csv, xlsx.');

        ImportReaderFactory::assertSupported('json');
    }

    public function test_supported_formats_lists_csv_and_xlsx_when_both_optional_dependencies_are_installed(): void
    {
        $this->assertSame(['csv', 'xlsx'], ImportReaderFactory::supportedFormats());
    }

    public function test_assert_any_supported_does_not_throw_when_at_least_csv_is_installed(): void
    {
        ImportReaderFactory::assertAnySupported();

        $this->addToAssertionCount(1);
    }

    public function test_assert_any_supported_throws_when_csv_is_unavailable(): void
    {
        // xlsx alone can never satisfy assertAnySupported() (the row-error report is
        // always CSV), so faking just league/csv as missing is enough to reach the
        // throw branch - via the namespaced class_exists() override in tests/Support/.
        OverrideFlags::$unavailableClasses = [CsvReader::class];

        try {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('Importing DataTable data requires the [league/csv] package');

            ImportReaderFactory::assertAnySupported();
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }

    public function test_supported_formats_never_offers_xlsx_without_csv(): void
    {
        OverrideFlags::$unavailableClasses = [CsvReader::class];

        try {
            $this->assertSame([], ImportReaderFactory::supportedFormats());
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }

        OverrideFlags::$unavailableClasses = [XlsxReader::class];

        try {
            $this->assertSame(['csv'], ImportReaderFactory::supportedFormats());
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }
}
