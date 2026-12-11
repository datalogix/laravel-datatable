<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportErrorReportWriter;
use Datalogix\DataTable\Import\ImportRowError;
use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use DateTimeImmutable;
use Illuminate\Support\HtmlString;
use League\Csv\Reader;
use League\Csv\Writer;
use LogicException;

uses(TestCase::class);

beforeEach(function () {
    $this->destination = tempnam(sys_get_temp_dir(), 'import-error-report-');
    unlink($this->destination);
});

afterEach(function () {
    if (file_exists($this->destination)) {
        unlink($this->destination);
    }

});

test('assert supported does not throw when league csv is installed', function () {
    ImportErrorReportWriter::assertSupported();

    $this->addToAssertionCount(1);
});

test('assert supported throws without league csv', function () {
    OverrideFlags::$unavailableClasses = [Writer::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [league/csv] package is required');

        ImportErrorReportWriter::assertSupported();
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

test('several messages and a sheet row number are written as they are', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name']);

    $writer->writeError(new ImportRowError('More!2', ['Name' => 'x'], ['First.', 'Second.']));
    $writer->close();

    $rows = array_values(iterator_to_array(Reader::from($this->destination)->setHeaderOffset(0)->getRecords()));

    expect($rows)->toBe([['row' => 'More!2', 'errors' => 'First. | Second.', 'Name' => 'x']]);
});

test('the first write error call lazily opens the writer and writes the header row', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name', 'Slug']);

    $writer->writeError(new ImportRowError(2, ['Name' => 'Hello', 'Slug' => 'hello'], ['Some error.']));
    $writer->close();

    $reader = Reader::from($this->destination, 'r');
    $reader->setHeaderOffset(0);

    expect($reader->getHeader())->toBe(['row', 'errors', 'Name', 'Slug']);

    $records = array_values(iterator_to_array($reader->getRecords()));
    expect($records)->toHaveCount(1);
    expect($records[0])->toBe([
        'row' => '2',
        'errors' => 'Some error.',
        'Name' => 'Hello',
        'Slug' => 'hello',
    ]);
});

test('a second write error call does not repeat the header row', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name']);

    $writer->writeError(new ImportRowError(2, ['Name' => 'First'], ['Error one.']));
    $writer->writeError(new ImportRowError(3, ['Name' => 'Second'], ['Error two.']));
    $writer->close();

    $contents = file_get_contents($this->destination);
    $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $contents), fn ($line) => $line !== ''));

    // One header line + two data lines, never a repeated header.
    expect($lines)->toHaveCount(3);
    expect($lines[0])->toBe(CsvDialect::BOM.'row,errors,Name');
});

test('the report columns never repeat a column of the file', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['row', '_row', 'errors']);

    $writer->writeError(new ImportRowError(2, ['row' => 'a', '_row' => 'b', 'errors' => 'c'], ['Some error.']));
    $writer->close();

    $reader = Reader::from($this->destination, 'r');
    $reader->setHeaderOffset(0);

    expect($reader->getHeader())->toBe(['__row', '_errors', 'row', '_row', 'errors']);
});

test('close without any prior write error call is a safe no op', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name']);

    $writer->close();

    $this->assertFileDoesNotExist($this->destination);
});

test('raw data values that look like csv formulas are sanitized on write', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name']);

    $writer->writeError(new ImportRowError(2, [
        'Name' => '=cmd|somefunction()',
    ], ['Some error.']));
    $writer->close();

    $reader = Reader::from($this->destination, 'r');
    $reader->setHeaderOffset(0);

    $records = array_values(iterator_to_array($reader->getRecords()));
    expect($records[0]['Name'])->toBe("'=cmd|somefunction()");
});

test('missing raw data columns are written as an empty string', function () {
    $writer = new ImportErrorReportWriter($this->destination, ['Name', 'Slug']);

    $writer->writeError(new ImportRowError(2, ['Name' => 'Hello'], ['Some error.']));
    $writer->close();

    $reader = Reader::from($this->destination, 'r');
    $reader->setHeaderOffset(0);

    $records = array_values(iterator_to_array($reader->getRecords()));
    expect($records[0]['Slug'])->toBe('');
});

test('values that are not strings are written as text instead of failing the report', function () {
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

    expect($rows[0])->toBe(['row' => '2', 'errors' => 'Broken.', 'Date' => '2026-01-02 03:04:05', 'Flag' => '1', 'Off' => '0', 'Empty' => '', 'Count' => '7', 'List' => '["a","b"]', 'Text' => 'plain']);
});
