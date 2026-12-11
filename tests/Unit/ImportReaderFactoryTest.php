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

beforeEach(function () {
    $this->files = [];
});

afterEach(function () {
    foreach ($this->files as $file) {
        if (file_exists($file)) {
            unlink($file);
        }
    }

    $this->files = [];

});

function importReaderFactoryMakeCsv(): string
{
    $path = tempnam(sys_get_temp_dir(), 'import-factory-');
    file_put_contents($path, "Name\nHello\n");
    test()->target->files[] = $path;

    return $path;
}

test('make reads the format case insensitively', function () {
    expect(ImportReaderFactory::make('XLSX', '/nonexistent.xlsx'))->toBeInstanceOf(XlsxImportReader::class);
    expect(ImportReaderFactory::make('Csv', importReaderFactoryMakeCsv()))->toBeInstanceOf(CsvImportReader::class);
});

test('make throws for an unsupported format', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Unsupported import format [json]. Supported formats: csv, xlsx.');

    ImportReaderFactory::make('json', importReaderFactoryMakeCsv());
});

test('assert supported does not throw for csv or xlsx', function () {
    ImportReaderFactory::assertSupported('csv');
    ImportReaderFactory::assertSupported('XLSX');

    $this->addToAssertionCount(2);
});

test('assert supported throws for an unsupported format', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Unsupported import format [json]. Supported formats: csv, xlsx.');

    ImportReaderFactory::assertSupported('json');
});

test('supported formats lists csv and xlsx when both optional dependencies are installed', function () {
    expect(ImportReaderFactory::supportedFormats())->toBe(['csv', 'xlsx']);
});

test('assert any supported does not throw when at least csv is installed', function () {
    ImportReaderFactory::assertAnySupported();

    $this->addToAssertionCount(1);
});

test('assert any supported throws when csv is unavailable', function () {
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
});

test('supported formats never offers xlsx without csv', function () {
    OverrideFlags::$unavailableClasses = [CsvReader::class];

    try {
        expect(ImportReaderFactory::supportedFormats())->toBe([]);
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('supported formats offers csv alone without openspout', function () {
    OverrideFlags::$unavailableClasses = [XlsxReader::class];

    try {
        expect(ImportReaderFactory::supportedFormats())->toBe(['csv']);
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('assert supported throws for xlsx without openspout', function () {
    OverrideFlags::$unavailableClasses = [XlsxReader::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [openspout/openspout] package is required to import DataTable data from XLSX.');

        ImportReaderFactory::assertSupported('xlsx');
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});
