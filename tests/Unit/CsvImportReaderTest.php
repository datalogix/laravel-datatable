<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\Readers\CsvImportReader;
use Datalogix\DataTable\Support\CsvDialect;
use League\Csv\SyntaxError;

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
 * The chunks as plain lists: the reader keys each row by its line in the file.
 */
function csvImportReaderChunks(CsvImportReader $reader, int $size): array
{
    return array_map(array_values(...), iterator_to_array($reader->chunks($size), false));
}

function csvImportReaderMakeCsv(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'csv-import-');
    file_put_contents($path, $contents);
    test()->target->files[] = $path;

    return $path;
}

test('header returns the column names', function () {
    $path = csvImportReaderMakeCsv("Name,Slug\nHello,hello\n");

    $reader = new CsvImportReader($path);

    expect($reader->header())->toBe(['Name', 'Slug']);
});

test('chunks yields no trailing partial chunk on an exact multiple', function () {
    $path = csvImportReaderMakeCsv("Name\nA\nB\nC\nD\n");

    $reader = new CsvImportReader($path);

    $chunks = csvImportReaderChunks($reader, 2);

    expect($chunks)->toHaveCount(2);
    expect($chunks[0])->toHaveCount(2);
    expect($chunks[1])->toHaveCount(2);
});

test('chunks yields a trailing partial chunk when there is a remainder', function () {
    $path = csvImportReaderMakeCsv("Name\nA\nB\nC\n");

    $reader = new CsvImportReader($path);

    $chunks = csvImportReaderChunks($reader, 2);

    expect($chunks)->toHaveCount(2);
    expect($chunks[0])->toHaveCount(2);
    expect($chunks[1])->toHaveCount(1);
});

test('a header only file yields zero chunks', function () {
    $path = csvImportReaderMakeCsv("Name\n");

    $reader = new CsvImportReader($path);

    $chunks = csvImportReaderChunks($reader, 10);

    expect($chunks)->toHaveCount(0);
});

test('header alone does not throw for duplicate column names', function () {
    // header() only returns the first non-blank row: duplicates are refused once chunks() combines it with
    // each row (see the test below).
    $path = csvImportReaderMakeCsv("Name,Name\nA,B\n");

    $reader = new CsvImportReader($path);

    expect($reader->header())->toBe(['Name', 'Name']);
});

test('duplicate header names throw a syntax error when reading chunks', function () {
    $path = csvImportReaderMakeCsv("Name,Name\nA,B\n");

    $reader = new CsvImportReader($path);

    $this->expectException(SyntaxError::class);

    csvImportReaderChunks($reader, 10);
});

test('a semicolon separated file saved by excel is split into its columns', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv(CsvDialect::BOM."Título;Slug\nOlá;ola\n"));

    expect($reader->header())->toBe(['Título', 'Slug']);
    expect(csvImportReaderChunks($reader, 10)[0])->toBe([['Título' => 'Olá', 'Slug' => 'ola']]);
});

test('a windows 1252 file is converted to utf8', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("T\xEDtulo,Pre\xE7o\nOl\xE1,\x80 10\n"));

    expect($reader->header())->toBe(['Título', 'Preço']);
    expect(csvImportReaderChunks($reader, 10)[0][0])->toBe(['Título' => 'Olá', 'Preço' => '€ 10']);
});

test('a utf8 file is read as is', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("Título,Preço\nOlá,€ 10\n"));

    expect(csvImportReaderChunks($reader, 10)[0][0])->toBe(['Título' => 'Olá', 'Preço' => '€ 10']);
});

/**
 * Each multi-byte character with the 64 KiB mark after each of its bytes but its last.
 */
dataset('splitCharacters', fn () => [
    'é cut after 1 byte' => ['é', 1],
    '€ cut after 1 byte' => ['€', 1],
    '€ cut after 2 bytes' => ['€', 2],
    '😀 cut after 1 byte' => ['😀', 1],
    '😀 cut after 2 bytes' => ['😀', 2],
    '😀 cut after 3 bytes' => ['😀', 3],
]);

test('a character split between two read blocks is still read as utf8', function (string $character, int $bytesBefore) {
    // The header line is 6 bytes ("Title\n"): the value line puts the 64 KiB mark $bytesBefore bytes into the character.
    $padding = str_repeat('a', 65536 - 6 - $bytesBefore);
    $reader = new CsvImportReader(csvImportReaderMakeCsv("Title\n{$padding}{$character}\n"));

    expect(csvImportReaderChunks($reader, 10)[0][0]['Title'])->toBe($padding.$character);
})->with('splitCharacters');

test('a windows 1252 byte far into a big file is still noticed', function () {
    $padding = str_repeat('a', 200000);
    $reader = new CsvImportReader(csvImportReaderMakeCsv("Title\n{$padding}\nOl\xE1\n"));

    expect(csvImportReaderChunks($reader, 10)[0][1]['Title'])->toBe('Olá');
});

test('a file ending in the middle of a character is not utf8', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("Title\nab\xC3"));

    expect(csvImportReaderChunks($reader, 10)[0][0]['Title'])->toBe('abÃ');
});

test('the empty cells excel leaves at the end of the header are dropped', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("name;email;;\nAda;ada@example.com;;\n"));

    expect($reader->header())->toBe(['name', 'email']);
    expect(csvImportReaderChunks($reader, 10)[0])->toBe([['name' => 'Ada', 'email' => 'ada@example.com']]);
});

test('the apostrophe an export put before a formula is taken off again', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("note,other,at\n'=SUM(A1),'plain,'@x\n"));

    expect(csvImportReaderChunks($reader, 10)[0])->toBe([['note' => '=SUM(A1)', 'other' => "'plain", 'at' => '@x']]);
});

test('the apostrophe before a number is the values own', function () {
    // Only the apostrophe an export would have put there: a number is no formula, so it never gets one.
    $reader = new CsvImportReader(csvImportReaderMakeCsv("a,b\n'-5,'+5511999999999\n"));

    expect(csvImportReaderChunks($reader, 10)[0])->toBe([['a' => "'-5", 'b' => "'+5511999999999"]]);
});

test('an empty file has no header', function () {
    $this->expectException(SyntaxError::class);

    (new CsvImportReader(csvImportReaderMakeCsv('')))->header();
});

test('blank lines before the header are skipped and rows are keyed by their line', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("\n\nname;email\nAda;ada@example.com\n\nBob;bob@example.com\n"));

    expect($reader->header())->toBe(['name', 'email']);
    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([4 => ['name' => 'Ada', 'email' => 'ada@example.com'], 6 => ['name' => 'Bob', 'email' => 'bob@example.com']]);
});

test('an exported header that looks like a formula comes back as it was', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("'-Discount,'=Total,'abc\n5,10,x\n"));

    expect($reader->header())->toBe(['-Discount', '=Total', "'abc"]);
    expect(csvImportReaderChunks($reader, 10)[0])->toBe([['-Discount' => '5', '=Total' => '10', "'abc" => 'x']]);
});

test('separator only lines are skipped', function () {
    // As Excel leaves them where cells were cleared, before the header and between or after the rows.
    $reader = new CsvImportReader(csvImportReaderMakeCsv("  \n;;\nname;email\nAda;ada@example.com\n;\n   \nBob;bob@example.com\n;;\n"));

    expect($reader->header())->toBe(['name', 'email']);
    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([4 => ['name' => 'Ada', 'email' => 'ada@example.com'], 7 => ['name' => 'Bob', 'email' => 'bob@example.com']]);
});

test('a quoted value spanning lines keeps the next row number', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("name,note\nAda,\"first\nsecond\"\nBob,x\n"));

    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([2 => ['name' => 'Ada', 'note' => "first\nsecond"], 3 => ['name' => 'Bob', 'note' => 'x']]);
});

/**
 * A blank line before a ";" header, of each kind the delimiter must not be told from.
 */
dataset('blankLinesBeforeTheHeader', fn () => [
    'a BOM alone' => [CsvDialect::BOM."\nname;email\nAda;a\n"],
    'a CRLF line' => ["\r\nname;email\r\nAda;a\r\n"],
    'a tab' => ["\t\nname;email\nAda;a\n"],
]);

test('the delimiter is told from the header past a blank line', function (string $contents) {
    $reader = new CsvImportReader(csvImportReaderMakeCsv($contents));

    expect($reader->header())->toBe(['name', 'email']);
    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([3 => ['name' => 'Ada', 'email' => 'a']]);
})->with('blankLinesBeforeTheHeader');

dataset('blankRecords', fn () => [
    'tabs' => ["\t;\t\n"],
    'a quoted carriage return' => ["\"\r\";\n"],
]);

test('a record of whitespace only cells is skipped', function (string $blankLine) {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("name;email\nAda;a\n{$blankLine}Bob;b\n"));

    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([2 => ['name' => 'Ada', 'email' => 'a'], 4 => ['name' => 'Bob', 'email' => 'b']]);
})->with('blankRecords');

test('a blank but not empty cell ending the header is dropped', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("name;email; \nAda;a; \n"));

    expect($reader->header())->toBe(['name', 'email']);
});

test('a row shorter than the header is padded and a longer one cut down', function () {
    $reader = new CsvImportReader(csvImportReaderMakeCsv("name,email,code\nAda\nBob,b,1,extra\n"));

    expect(iterator_to_array($reader->chunks(10), false)[0])->toBe([2 => ['name' => 'Ada', 'email' => null, 'code' => null], 3 => ['name' => 'Bob', 'email' => 'b', 'code' => '1']]);
});
