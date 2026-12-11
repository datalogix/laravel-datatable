<?php

namespace Datalogix\DataTable\Tests\Unit;

use Closure;
use Datalogix\DataTable\Import\Readers\XlsxImportReader;
use DateInterval;
use DateTimeImmutable;
use ErrorException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use Throwable;
use ZipArchive;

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

/**
 * The chunks as plain lists: the reader keys each row by its number in the sheet.
 */
function xlsxImportReaderChunks(XlsxImportReader $reader, int $size): array
{
    return array_map(array_values(...), iterator_to_array($reader->chunks($size), false));
}

/**
 * A path ending in .xlsx (openspout picks the format by it): the empty file tempnam() made goes too.
 */
function makePath(): string
{
    $base = tempnam(sys_get_temp_dir(), 'xlsx-import-');
    $path = $base.'.xlsx';
    test()->target->files[] = $base;
    test()->target->files[] = $path;

    return $path;
}

function makeXlsx(array $rows): string
{
    return makeWorkbook($rows);
}

/**
 * A file with a sheet for each list of rows.
 */
function makeWorkbook(array ...$sheets): string
{
    $path = makePath();

    $writer = new XlsxWriter;
    $writer->openToFile($path);

    foreach ($sheets as $index => $rows) {
        if ($index > 0) {
            $writer->addNewSheetAndMakeItCurrent();
        }

        foreach ($rows as $row) {
            $writer->addRow($row instanceof Row ? $row : Row::fromValues($row));
        }
    }

    $writer->close();

    return $path;
}

test('header returns the first row values', function () {
    $path = makeXlsx([
        ['Name', 'Slug'],
        ['Hello', 'hello'],
    ]);

    $reader = new XlsxImportReader($path);

    expect($reader->header())->toBe(['Name', 'Slug']);
});

test('header returns duplicate names for the import to refuse under the file field', function () {
    $path = makeXlsx([
        ['Name', 'Name'],
        ['A', 'B'],
    ]);

    expect((new XlsxImportReader($path))->header())->toBe(['Name', 'Name']);
});

test('the empty cells excel leaves at the end of the header are dropped', function () {
    $path = makeXlsx([
        ['Name', 'Email', '', ''],
        ['Ada', 'ada@example.com', 'x', ''],
    ]);

    $reader = new XlsxImportReader($path);

    expect($reader->header())->toBe(['Name', 'Email']);
    expect(xlsxImportReaderChunks($reader, 10)[0])->toBe([['Name' => 'Ada', 'Email' => 'ada@example.com']]);
});

test('chunks right pads a row with fewer cells than the header', function () {
    $path = makeXlsx([
        ['Name', 'Slug', 'IsAdmin'],
        ['Hello'],
    ]);

    $reader = new XlsxImportReader($path);

    $chunks = xlsxImportReaderChunks($reader, 10);

    expect($chunks)->toHaveCount(1);
    expect($chunks[0][0])->toBe([
        'Name' => 'Hello',
        'Slug' => null,
        'IsAdmin' => null,
    ]);
});

test('chunks truncates a row with more cells than the header', function () {
    $path = makeXlsx([
        ['Name', 'Slug'],
        ['Hello', 'hello', 'extra-value'],
    ]);

    $reader = new XlsxImportReader($path);

    $chunks = xlsxImportReaderChunks($reader, 10);

    expect($chunks)->toHaveCount(1);
    expect($chunks[0][0])->toBe([
        'Name' => 'Hello',
        'Slug' => 'hello',
    ]);
});

test('a header only file yields zero chunks', function () {
    $path = makeXlsx([
        ['Name', 'Slug'],
    ]);

    $reader = new XlsxImportReader($path);

    $chunks = xlsxImportReaderChunks($reader, 10);

    expect($chunks)->toHaveCount(0);
});

test('chunks yields no trailing partial chunk on an exact multiple', function () {
    $path = makeXlsx([
        ['Name'],
        ['A'],
        ['B'],
        ['C'],
        ['D'],
    ]);

    $reader = new XlsxImportReader($path);

    $chunks = xlsxImportReaderChunks($reader, 2);

    expect($chunks)->toHaveCount(2);
    expect($chunks[0])->toHaveCount(2);
    expect($chunks[1])->toHaveCount(2);
});

test('chunks yields a trailing partial chunk when there is a remainder', function () {
    $path = makeXlsx([
        ['Name'],
        ['A'],
        ['B'],
        ['C'],
    ]);

    $reader = new XlsxImportReader($path);

    $chunks = xlsxImportReaderChunks($reader, 2);

    expect($chunks)->toHaveCount(2);
    expect($chunks[0])->toHaveCount(2);
    expect($chunks[1])->toHaveCount(1);
});

test('date and time cells come back as plain strings like a csv', function () {
    $date = formatted('dd/mm/yyyy');
    $dateTime = formatted('dd/mm/yyyy hh:mm');

    $reader = new XlsxImportReader(makeXlsx([
        ['Title', 'Published', 'Updated', 'Duration'],
        new Row([
            Cell::fromValue('Hello'),
            Cell::fromValue(new DateTimeImmutable('2026-01-02'), $date),
            Cell::fromValue(new DateTimeImmutable('2026-01-02 13:45:10'), $dateTime),
            Cell::fromValue(new DateInterval('PT1H30M'), formatted('[hh]:mm:ss')),
        ]),
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0][0])->toBe(['Title' => 'Hello', 'Published' => '2026-01-02', 'Updated' => '2026-01-02 13:45:10', 'Duration' => '01:30:00']);
});

test('a date in the header is read as its text', function () {
    $path = makeXlsx([
        new Row([Cell::fromValue('Name'), Cell::fromValue(new DateTimeImmutable('2026-01-01'), formatted('dd/mm/yyyy'))]),
        ['Ada', 10],
    ]);

    expect((new XlsxImportReader($path))->header())->toBe(['Name', '2026-01-01']);
});

test('sheets that go on with the same header are read and others end the import', function () {
    $path = makeWorkbook([['Name'], ['A']], [['Name'], ['B']], [['Notes'], ['not a row']]);

    $rows = array_merge(...xlsxImportReaderChunks(new XlsxImportReader($path), 10));

    expect($rows)->toBe([['Name' => 'A'], ['Name' => 'B']]);
});

test('rows are keyed by their number in the sheet', function () {
    $path = makePath();

    $writer = new XlsxWriter;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['Name']));
    $writer->addRow(Row::fromValues(['ann']));
    $writer->addRow(Row::fromValues(['bob']));
    $writer->addNewSheetAndMakeItCurrent();
    $writer->getCurrentSheet()->setName('More');
    $writer->addRow(Row::fromValues(['Name']));
    $writer->addRow(Row::fromValues(['cid']));
    $writer->close();

    $chunk = iterator_to_array((new XlsxImportReader($path))->chunks(10), false)[0];

    expect(array_keys($chunk))->toBe([2, 3, 'More!2']);
});

test('rows after blank rows keep their number in the sheet', function () {
    $path = makeXlsx([
        [],
        ['Name'],
        ['ann'],
        [],
        [],
        ['bob'],
    ]);

    $reader = new XlsxImportReader($path);
    $chunk = iterator_to_array($reader->chunks(10), false)[0];

    expect($reader->header())->toBe(['Name']);
    expect($chunk)->toBe([3 => ['Name' => 'ann'], 6 => ['Name' => 'bob']]);
});

test('number and boolean cells come back as the strings a csv has', function () {
    $reader = new XlsxImportReader(makeXlsx([
        ['Code', 'Price', 'Active', 'Empty'],
        [7, 12.5, true, null],
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0][0])->toBe(['Code' => '7', 'Price' => '12.5', 'Active' => '1', 'Empty' => null]);
});

test('an empty cell between others comes back empty and the ones ending the row as null', function () {
    // As in a CSV: "a,,c" has an empty middle field, and a row that ends early has nothing for the rest. On
    // openspout 4 and 5 alike, though 5 fills every row up to the sheet's width.
    $reader = new XlsxImportReader(makeXlsx([
        ['Name', 'Slug', 'Code', 'Notes'],
        ['Hello', null, 7, null],
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0][0])->toBe(['Name' => 'Hello', 'Slug' => '', 'Code' => '7', 'Notes' => null]);
});

test('a time cell comes back as its time', function () {
    $reader = new XlsxImportReader(makeXlsx([
        ['Title', 'Starts'],
        new Row([Cell::fromValue('Hello'), Cell::fromValue(new DateTimeImmutable('1899-12-30 08:30:00'), formatted('hh:mm'))]),
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0][0])->toBe(['Title' => 'Hello', 'Starts' => '08:30:00']);
});

test('a negative duration keeps its sign', function () {
    $reader = new XlsxImportReader(makeXlsx([
        ['Title', 'Delay'],
        new Row([Cell::fromValue('Hello'), Cell::fromValue(-0.0625, formatted('[hh]:mm:ss'))]),
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0][0])->toBe(['Title' => 'Hello', 'Delay' => '-01:30:00']);
});

test('a blank first sheet is skipped for the header', function () {
    $path = makeWorkbook([], [['Name'], ['Ada']]);

    $reader = new XlsxImportReader($path);

    expect($reader->header())->toBe(['Name']);
    expect(xlsxImportReaderChunks($reader, 10)[0])->toBe([['Name' => 'Ada']]);
});

test('an error cell comes back as its text', function () {
    $path = withSheetXml('<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c><c r="B1" t="inlineStr"><is><t>Total</t></is></c></row>'
        .'<row r="2"><c r="A2" t="inlineStr"><is><t>Ada</t></is></c><c r="B2" t="e"><v>#N/A</v></c></row>');

    expect(xlsxImportReaderChunks(new XlsxImportReader($path), 10)[0])->toBe([['Name' => 'Ada', 'Total' => '#N/A']]);
});

test('a cell libxml cannot parse fails as an unreadable file', function () {
    // Past libxml's limit for one text node (10,000,000 bytes without XML_PARSE_HUGE): read lazily, the row
    // only fails once openspout expands its cell.
    $path = withSheetXml('<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c></row>'
        .'<row r="2"><c r="A2" t="inlineStr"><is><t>'.str_repeat('a', 10_000_001).'</t></is></c></row>');

    $previous = libxml_use_internal_errors(false);

    // As in a Laravel app, where the warning XMLReader::expand() gives is thrown as an ErrorException.
    set_error_handler(static fn (int $level, string $message): never => throw new ErrorException($message, 0, $level));

    try {
        xlsxImportReaderChunks(new XlsxImportReader($path), 10);
        $this->fail('The unreadable cell was read.');
    } catch (IOException $exception) {
        expect($exception->getMessage())->toStartWith('The XLSX file could not be read: ');
        expect(libxml_use_internal_errors($previous))->toBeFalse('The libxml setting was not restored.');
    } finally {
        restore_error_handler();
        libxml_use_internal_errors($previous);
    }
});

/**
 * A one-sheet file whose sheet data is $rowsXml, written by hand: openspout writes neither error cells nor
 * malformed ones.
 */
function withSheetXml(string $rowsXml): string
{
    $path = makeXlsx([['placeholder']]);

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString(
        'xl/worksheets/sheet1.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rowsXml.'</sheetData></worksheet>',
    );
    $zip->close();

    return $path;
}

/**
 * A cell style with a number format: openspout 5's Style is immutable (withFormat()), 4's is set in place.
 */
function formatted(string $format): Style
{
    return method_exists(Style::class, 'withFormat') ? (new Style)->withFormat($format) : (new Style)->setFormat($format);
}

dataset('exceptionsRethrownAsTheyAre', fn () => [
    // Even with an XML error pending: openspout already said what was wrong.
    'an openspout exception after an XML error' => [new IOException('The sheet is gone.'), true],
    // No XML error behind it: a bug, not an unreadable file.
    'another exception without an XML error' => [new RuntimeException('A bug.'), false],
]);

test('reading xml rethrows an exception as it is', function (Throwable $exception, bool $withXmlError) {
    try {
        XlsxImportReaderProbe::probeReadingXml(function () use ($exception, $withXmlError): never {
            if ($withXmlError) {
                simplexml_load_string('<unclosed>');
            }

            throw $exception;
        });
        $this->fail('The exception was swallowed.');
    } catch (Throwable $thrown) {
        expect($thrown)->toBe($exception);
    }
})->with('exceptionsRethrownAsTheyAre');

test('trailing zero and false cells are values not missing cells', function () {
    $reader = new XlsxImportReader(makeXlsx([
        ['Name', 'Count'],
        ['Ada', 0],
        ['Bob', false],
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0])->toBe([['Name' => 'Ada', 'Count' => '0'], ['Name' => 'Bob', 'Count' => '0']]);
});

test('header is the first sheets even when a later sheet has another', function () {
    $path = makeWorkbook([['Name'], ['A']], [['Notes'], ['x']]);

    expect((new XlsxImportReader($path))->header())->toBe(['Name']);
});

test('a row of empty cells is skipped as blank', function () {
    // As Excel leaves a row whose cells were cleared: openspout reads each empty cell as "".
    $path = withSheetXml('<row r="1"><c r="A1" t="inlineStr"><is><t>Name</t></is></c></row>'
        .'<row r="2"><c r="A2"/></row>'
        .'<row r="3"><c r="A3" t="inlineStr"><is><t>Ada</t></is></c></row>');

    expect(iterator_to_array((new XlsxImportReader($path))->chunks(10), false)[0])->toBe([3 => ['Name' => 'Ada']]);
});

test('a file without rows has an empty header and no chunks', function () {
    $path = makeXlsx([]);

    expect((new XlsxImportReader($path))->header())->toBe([]);
    expect(xlsxImportReaderChunks(new XlsxImportReader($path), 10))->toBe([]);
});

test('a duration over a day keeps all its hours', function () {
    $reader = new XlsxImportReader(makeXlsx([
        ['Title', 'Duration'],
        new Row([Cell::fromValue('Hello'), Cell::fromValue(1.5, formatted('[hh]:mm:ss'))]),
    ]));

    expect(xlsxImportReaderChunks($reader, 10)[0])->toBe([['Title' => 'Hello', 'Duration' => '36:00:00']]);
});

class XlsxImportReaderProbe extends XlsxImportReader
{
    public static function probeReadingXml(Closure $read): mixed
    {
        return static::readingXml($read);
    }
}

test('the header and the chunks after it are read from one opening of the file, a second read opens it again', function () {
    $path = makeWorkbook([['Title'], ['A'], ['B']], [['Title'], ['C']]);

    $reader = new class($path) extends XlsxImportReader
    {
        public int $opened = 0;

        protected function makeReader(): Reader
        {
            $this->opened++;

            return parent::makeReader();
        }
    };

    expect($reader->header())->toBe(['Title'])
        ->and(xlsxImportReaderChunks($reader, 10))->toBe([[['Title' => 'A'], ['Title' => 'B'], ['Title' => 'C']]])
        ->and($reader->opened)->toBe(1)
        ->and(xlsxImportReaderChunks($reader, 10))->toHaveCount(1)
        ->and($reader->opened)->toBe(2);
});

test('a header that fails to read closes the file, so the next read opens it again', function () {
    $path = makeXlsx([['Title'], ['A']]);

    $reader = new class($path) extends XlsxImportReader
    {
        public bool $fail = true;

        protected function headerOf(array $cells): array
        {
            if ($this->fail) {
                $this->fail = false;

                throw new RuntimeException('Unreadable.');
            }

            return parent::headerOf($cells);
        }
    };

    expect(fn () => $reader->header())->toThrow(RuntimeException::class, 'Unreadable.')
        ->and($reader->header())->toBe(['Title']);
});
