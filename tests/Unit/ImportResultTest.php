<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportResult;

test('it defaults every counter to zero', function () {
    $result = new ImportResult;

    expect($result->processed)->toBe(0);
    expect($result->created)->toBe(0);
    expect($result->updated)->toBe(0);
    expect($result->errorCount)->toBe(0);
    expect($result->rolledBack)->toBeFalse();
    expect($result->hasErrors())->toBeFalse();
});

test('with chunk returns a new instance with accumulated sums', function () {
    $original = new ImportResult(processed: 2, created: 1, updated: 1, errorCount: 0);

    $next = $original->withChunk(processed: 3, created: 1, updated: 1, errorCount: 1);

    $this->assertNotSame($original, $next);

    // The original instance is untouched (immutability).
    expect($original->processed)->toBe(2);
    expect($original->created)->toBe(1);
    expect($original->updated)->toBe(1);
    expect($original->errorCount)->toBe(0);

    expect($next->processed)->toBe(5);
    expect($next->created)->toBe(2);
    expect($next->updated)->toBe(2);
    expect($next->errorCount)->toBe(1);
});

test('rolled back keeps the processed and error counts and zeroes the writes', function () {
    $result = (new ImportResult(10, 6, 3, 1))->rolledBack();

    expect($result->processed)->toBe(10);
    expect($result->created)->toBe(0);
    expect($result->updated)->toBe(0);
    expect($result->errorCount)->toBe(1);
    expect($result->rolledBack)->toBeTrue();
});

dataset('hasErrorsProvider', fn () => [
    'false at the zero boundary' => [0, false],
    'true as soon as one error is recorded' => [1, true],
]);

test('has errors counts from one error', function (int $errorCount, bool $expected) {
    expect((new ImportResult(errorCount: $errorCount))->hasErrors())->toBe($expected);
})->with('hasErrorsProvider');
