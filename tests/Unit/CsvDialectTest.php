<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\CsvDialect;
use Datalogix\DataTable\Tests\TestCase;
use TALLKit\TALLKit;

uses(TestCase::class);

dataset('localeDelimiters', fn () => [
    'en writes decimals with a point' => ['en', ','],
    'pt_BR writes decimals with a comma' => ['pt_BR', ';'],
    'de writes decimals with a comma' => ['de', ';'],
]);

test('the export delimiter follows the locale like excel does', function (string $locale, string $delimiter) {
    app()->setLocale($locale);

    expect(CsvDialect::exportDelimiter())->toBe($delimiter);
})->with('localeDelimiters');

test('a configured export delimiter wins over the locale', function () {
    app()->setLocale('pt_BR');
    config(['datatable.export.csv.delimiter' => '|']);

    expect(CsvDialect::exportDelimiter())->toBe('|');
});

test('an empty configured export delimiter falls back to the locale', function () {
    app()->setLocale('en');
    config(['datatable.export.csv.delimiter' => '']);

    expect(CsvDialect::exportDelimiter())->toBe(',');
});

test('the export delimiter falls back to a comma without intl', function () {
    app()->setLocale('pt_BR');
    app()->instance(TALLKit::class, \Mockery::mock(TALLKit::class)->makePartial()->shouldReceive('hasIntl')->andReturn(false)->getMock());

    expect(CsvDialect::exportDelimiter())->toBe(',');
});

test('the export delimiter follows the configured tallkit decimal separator', function () {
    app()->setLocale('en');
    config(['tallkit.number.decimal_separator' => ',', 'tallkit.number.thousands_separator' => '.']);

    expect(CsvDialect::exportDelimiter())->toBe(';');
});

dataset('configuredExportDelimiters', fn () => [
    'none' => [null, [',', ';']],
    'empty' => ['', [',', ';']],
    'a comma, already offered' => [',', [',', ';']],
    'a semicolon, already offered' => [';', [',', ';']],
    'a tab' => ["\t", [',', ';', "\t"]],
]);

test('the separators offered add the configured one only when it is a new one', function (?string $configured, array $expected) {
    config(['datatable.export.csv.delimiter' => $configured]);

    expect(CsvDialect::exportDelimiters())->toBe($expected);
})->with('configuredExportDelimiters');

test('the bom is on by default', function () {
    expect(CsvDialect::exportBom())->toBeTrue();
});

test('the bom can be turned off', function () {
    config(['datatable.export.csv.bom' => false]);

    expect(CsvDialect::exportBom())->toBeFalse();
});

dataset('headerLines', fn () => [
    'comma' => ["title,slug\n", ','],
    'semicolon' => ["title;slug;body\n", ';'],
    'tab' => ["title\tslug\n", "\t"],
    'pipe' => ["title|slug\n", '|'],
    'commas outnumbering a semicolon' => ["a,b,c;d\n", ','],
    'separators inside quotes do not count' => ['"Name, full";"Price, BRL"'."\n", ';'],
    'a single column falls back to a comma' => ["title\n", ','],
    'an empty line falls back to a comma' => ['', ','],
]);

test('the delimiter is detected from the header line', function (string $headerLine, string $delimiter) {
    expect(CsvDialect::detectDelimiter($headerLine))->toBe($delimiter);
})->with('headerLines');

dataset('pickedDelimiters', fn () => [
    'semicolon' => [';', ';'],
    'comma' => [',', ','],
    'a pipe, not offered' => ['|', ','],
    'empty' => ['', ','],
]);

test('a picked separator is used only when it is one that can be picked', function (string $picked, string $expected) {
    app()->setLocale('en');

    expect(CsvDialect::exportDelimiter($picked))->toBe($expected);
})->with('pickedDelimiters');

dataset('thousandsGroupedDecimals', fn () => [
    'one group' => ['1.234,56', '1234.56'],
    'two groups, negative, padded' => [' -1.234.567,5 ', '-1234567.5'],
    'explicit plus sign' => ['+1.234,5', '+1234.5'],
    // Not grouped by three: not a number this reads, left for validation.
    'a group of two' => ['12.34,5', '12.34,5'],
    'four digits before the first point' => ['1234.567,5', '1234.567,5'],
    'no decimal comma' => ['1.234', '1.234'],
]);

test('a decimal comma after thousands points is read as a number', function (string $value, string $expected) {
    app()->setLocale('en');

    expect(CsvDialect::normalizeDecimal($value))->toBe($expected);
})->with('thousandsGroupedDecimals');

test('normalize decimal leaves a non string alone', function () {
    expect(CsvDialect::normalizeDecimal(12))->toBe(12);
    expect(CsvDialect::normalizeDecimal(null))->toBeNull();
});
