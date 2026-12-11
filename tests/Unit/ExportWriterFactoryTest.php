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

dataset('formats', fn () => [
    'csv' => ['csv', CsvExportWriter::class],
    'CSV' => ['CSV', CsvExportWriter::class],
    'Csv' => ['Csv', CsvExportWriter::class],
    'xlsx' => ['xlsx', XlsxExportWriter::class],
    'XLSX' => ['XLSX', XlsxExportWriter::class],
    'Xlsx' => ['Xlsx', XlsxExportWriter::class],
]);

test('make is case insensitive', function (string $format, string $writer) {
    expect(ExportWriterFactory::make($format, sys_get_temp_dir().'/x.'.strtolower($format)))->toBeInstanceOf($writer);
})->with('formats');

test('make throws for an unsupported format', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Unsupported export format [pdf]. Supported formats: csv, xlsx.');

    ExportWriterFactory::make('pdf', sys_get_temp_dir().'/x.pdf');
});

test('assert supported throws for an unsupported format', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Unsupported export format [pdf]. Supported formats: csv, xlsx.');

    ExportWriterFactory::assertSupported('pdf');
});

test('supported formats returns csv and xlsx in this environment', function () {
    expect(ExportWriterFactory::supportedFormats())->toBe(['csv', 'xlsx']);
});

test('assert any supported throws when no package is installed', function () {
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
});

test('supported formats leave out xlsx without openspout', function () {
    OverrideFlags::$unavailableClasses = [XlsxWriter::class];

    try {
        expect(ExportWriterFactory::supportedFormats())->toBe(['csv']);
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('supported formats leave out csv without league csv', function () {
    OverrideFlags::$unavailableClasses = [CsvWriter::class];

    try {
        expect(ExportWriterFactory::supportedFormats())->toBe(['xlsx']);
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});
