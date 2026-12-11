<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\Writers\XlsxExportWriter;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

uses(TestCase::class);

beforeEach(function () {
    $this->tempFiles = [];
});

function xlsxExportWriterTempFile(): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-export-test-');
    test()->target->tempFiles[] = $path;

    return $path;
}

afterEach(function () {
    foreach ($this->tempFiles as $path) {
        @unlink($path);
    }

    $this->tempFiles = [];

});

function readRows(string $path): array
{
    $reader = new Reader;
    $reader->open($path);

    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();

    return $rows;
}

/**
 * @return array<int, array<int, array<int, mixed>>>
 */
function readSheets(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[] = array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator(), false));
    }

    $reader->close();

    return $sheets;
}

test('writing before open is a safe no op', function () {
    // Regression test for the fix: the $writer property is now nullable and every
    // write method uses the nullsafe operator, so calling writeHeader()/writeRow()/
    // close() before open() must not fatal-error.
    $writer = new XlsxExportWriter($path = xlsxExportWriterTempFile());

    $writer->writeHeader(['Name', 'Age']);
    $writer->writeRow(['Alice', '30']);
    $writer->close();

    expect(filesize($path))->toBe(0);
});

test('it writes a header and rows that round trip through a real file', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new XlsxExportWriter($path);

    $writer->open();
    $writer->writeHeader(['Name', 'Age']);
    $writer->writeRow(['Alice', '30']);
    $writer->writeRow(['Bob', '25']);
    $writer->close();

    $rows = readRows($path);

    expect($rows[0])->toBe(['Name', 'Age']);
    expect($rows[1])->toBe(['Alice', '30']);
    expect($rows[2])->toBe(['Bob', '25']);
});

test('close after open without any rows still produces a valid file', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new XlsxExportWriter($path);

    $writer->open();
    $writer->close();

    expect($path)->toBeFile();
    expect(readRows($path))->toBe([]);
});

test('a string starting with an equals sign is written as text not as a formula', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new XlsxExportWriter($path);

    $writer->open();
    $writer->writeHeader(['=Name', 'Total']);
    $writer->writeRow(['=HYPERLINK("http://evil","click")', 12.5]);
    $writer->close();

    $zip = new \ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    $this->assertStringNotContainsString('<f>', $sheet);
    expect(readRows($path)[0])->toBe(['=Name', 'Total']);
    expect(readRows($path)[1])->toBe(['=HYPERLINK("http://evil","click")', 12.5]);
});

test('a cell longer than excel holds is cut to its limit instead of failing the export', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new XlsxExportWriter($path);

    $writer->open();
    $writer->writeRow([str_repeat('a', XlsxExportWriter::MAX_CELL_LENGTH + 10)]);
    $writer->close();

    expect(mb_strlen(readRows($path)[0][0]))->toBe(XlsxExportWriter::MAX_CELL_LENGTH);
});

test('a multibyte cell is measured and cut in characters not bytes', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new XlsxExportWriter($path);

    $writer->open();
    $writer->writeRow([str_repeat('é', XlsxExportWriter::MAX_CELL_LENGTH)]);
    $writer->writeRow([str_repeat('é', XlsxExportWriter::MAX_CELL_LENGTH + 10)]);
    $writer->close();

    $rows = readRows($path);

    expect($rows[0][0])->toBe(str_repeat('é', XlsxExportWriter::MAX_CELL_LENGTH));
    expect($rows[1][0])->toBe(str_repeat('é', XlsxExportWriter::MAX_CELL_LENGTH));
});

test('a full sheet goes on in a new one that starts with the header again', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new SmallSheetXlsxExportWriter($path);

    $writer->open();
    $writer->writeHeader(['Name']);

    foreach (['A', 'B', 'C', 'D'] as $name) {
        $writer->writeRow([$name]);
    }

    $writer->close();

    expect(readSheets($path))->toBe([[['Name'], ['A'], ['B']], [['Name'], ['C'], ['D']]]);
});

test('a full sheet without a header goes on in a new one without one', function () {
    $path = xlsxExportWriterTempFile();
    $writer = new SmallSheetXlsxExportWriter($path);

    $writer->open();

    foreach (['A', 'B', 'C', 'D'] as $name) {
        $writer->writeRow([$name]);
    }

    $writer->close();

    expect(readSheets($path))->toBe([[['A'], ['B'], ['C']], [['D']]]);
});

test('it fails with how to install openspout when it is missing', function () {
    OverrideFlags::$unavailableClasses = [Writer::class];

    try {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [openspout/openspout] package is required to export DataTable data as XLSX. Install it with: composer require openspout/openspout');

        new XlsxExportWriter(sys_get_temp_dir().'/x.xlsx');
    } finally {
        OverrideFlags::$unavailableClasses = [];
    }
});

class SmallSheetXlsxExportWriter extends XlsxExportWriter
{
    public const MAX_SHEET_ROWS = 3;
}
