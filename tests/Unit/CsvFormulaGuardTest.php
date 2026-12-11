<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\CsvFormulaGuard;

test('it leaves an empty string untouched', function () {
    expect(CsvFormulaGuard::sanitize(''))->toBe('');
});

test('it leaves a safe value untouched', function () {
    expect(CsvFormulaGuard::sanitize('Hello world'))->toBe('Hello world');
});

dataset('formulaLikeValues', fn () => [
    'equals sign' => ['=SUM(A1:A2)'],
    'plus sign' => ['+1+2'],
    'minus sign' => ['-1+2'],
    'minus sign before a hex literal' => ['-0x1'],
    'at sign' => ['@example.com'],
    'tab' => ["\tTabbed"],
    'carriage return' => ["\rCarriage"],
]);

test('it prefixes values that start with a formula trigger character', function (string $value) {
    expect(CsvFormulaGuard::sanitize($value))->toBe("'".$value);
})->with('formulaLikeValues');

dataset('numericValues', fn () => [
    'phone number with a plus sign' => ['+5511999999999'],
    'negative number with leading zeros' => ['-0012'],
    'negative decimal' => ['-12.50'],
]);

test('it leaves numeric text alone since it is no formula', function (string $value) {
    expect(CsvFormulaGuard::sanitize($value))->toBe($value);
})->with('numericValues');

test('sanitize row guards strings and leaves other values alone', function () {
    expect(CsvFormulaGuard::sanitizeRow(['=cmd', 'safe', -12.5, -3, null, true]))->toBe(["'=cmd", 'safe', -12.5, -3, null, true]);
});
