<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\Writers\CsvExportWriter;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use League\Csv\Reader;
use League\Csv\Writer;
use LogicException;

uses(TestCase::class);

beforeEach(function () {
    $this->tempFiles = [];
});

function csvExportWriterTempFile(): string
{
    $path = tempnam(sys_get_temp_dir(), 'csv-export-test-');
    test()->target->tempFiles[] = $path;

    return $path;
}

afterEach(function () {
    foreach ($this->tempFiles as $path) {
        @unlink($path);
    }

    $this->tempFiles = [];

});

test('writing before open is a safe no op', function () {
    $writer = new CsvExportWriter($path = csvExportWriterTempFile());

    // No open() call: writeHeader()/writeRow()/close() must not throw.
    $writer->writeHeader(['Name', 'Age']);
    $writer->writeRow(['Alice', '30']);
    $writer->close();

    expect(filesize($path))->toBe(0);
});

test('it writes a header and rows that round trip through a real file', function () {
    $path = csvExportWriterTempFile();
    $writer = new CsvExportWriter($path);

    $writer->open();
    $writer->writeHeader(['Name', 'Age']);
    $writer->writeRow(['Alice', '30']);
    $writer->writeRow(['Bob', '25']);
    $writer->close();

    $reader = Reader::from($path, 'r');
    $rows = iterator_to_array($reader, false);

    expect($rows[0])->toBe(['Name', 'Age']);
    expect($rows[1])->toBe(['Alice', '30']);
    expect($rows[2])->toBe(['Bob', '25']);
});

test('it writes to the php output stream destination', function () {
    $writer = new CsvExportWriter('php://output');

    ob_start();
    $writer->open();
    $writer->writeHeader(['Name', 'Age']);
    $writer->writeRow(['Alice', '30']);
    $writer->close();
    $content = ob_get_clean();

    expect($content)->toBe(CsvDialect::BOM."Name,Age\nAlice,30\n");
});

test('it writes with the delimiter of the locale so excel splits the columns', function () {
    app()->setLocale('pt_BR');

    $writer = new CsvExportWriter($path = csvExportWriterTempFile());
    $writer->open();
    $writer->writeHeader(['Título', 'Preço']);
    $writer->writeRow(['Olá', '10,50']);
    $writer->close();

    expect(file_get_contents($path))->toBe(CsvDialect::BOM."Título;Preço\nOlá;10,50\n");
});

test('the bom can be turned off', function () {
    config(['datatable.export.csv.bom' => false]);

    $writer = new CsvExportWriter($path = csvExportWriterTempFile());
    $writer->open();
    $writer->writeHeader(['Name']);
    $writer->close();

    expect(file_get_contents($path))->toBe("Name\n");
});

test('it guards formula like headings and cells but not numbers', function () {
    $path = csvExportWriterTempFile();
    $writer = new CsvExportWriter($path);

    $writer->open();
    $writer->writeHeader(['=Name', 'Total']);
    $writer->writeRow(['=HYPERLINK("http://evil")', -12.5]);
    $writer->close();

    $rows = iterator_to_array(Reader::from($path, 'r'), false);

    expect($rows[0])->toBe(["'=Name", 'Total']);
    expect($rows[1])->toBe(["'=HYPERLINK(\"http://evil\")", '-12.5']);
});

test('numbers are written with a decimal comma where fields are split by a semicolon', function () {
    $writer = new CsvExportWriter($path = csvExportWriterTempFile(), ';');
    $writer->open();
    $writer->writeHeader(['Price', 'Stock']);
    $writer->writeRow([-1234.5, 7]);
    $writer->close();

    expect(file_get_contents($path))->toBe(CsvDialect::BOM."Price;Stock\n-1234,5;7\n");
});

test('numbers keep their decimal point where fields are split by a comma', function () {
    $writer = new CsvExportWriter($path = csvExportWriterTempFile(), ',');
    $writer->open();
    $writer->writeRow([1234.5]);
    $writer->close();

    expect(file_get_contents($path))->toBe(CsvDialect::BOM."1234.5\n");
});

test('text that looks like a number keeps its point where fields are split by a semicolon', function () {
    $writer = new CsvExportWriter($path = csvExportWriterTempFile(), ';');
    $writer->open();
    $writer->writeRow(['1.5', 1.5]);
    $writer->close();

    expect(file_get_contents($path))->toBe(CsvDialect::BOM."1.5;1,5\n");
});

test('it fails with how to install league csv when it is missing', function () {
    OverrideFlags::$unavailableClasses = [Writer::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [league/csv] package is required to export DataTable data as CSV. Install it with: composer require league/csv');

        new CsvExportWriter(sys_get_temp_dir().'/x.csv');
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});
