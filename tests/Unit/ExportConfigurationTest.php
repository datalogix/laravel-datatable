<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('it allows every column when neither only nor except are set', function () {
    $config = new ExportConfiguration;

    expect($config->isColumnExportable('title'))->toBeTrue();
    expect($config->isColumnExportable('anything'))->toBeTrue();
});

test('only restricts exportable columns to the given list', function () {
    $config = (new ExportConfiguration)->only(['title']);

    expect($config->isColumnExportable('title'))->toBeTrue();
    expect($config->isColumnExportable('slug'))->toBeFalse();
});

test('except excludes the given columns', function () {
    $config = (new ExportConfiguration)->except(['slug']);

    expect($config->isColumnExportable('title'))->toBeTrue();
    expect($config->isColumnExportable('slug'))->toBeFalse();
});

test('when both only and except are set except wins for overlapping columns', function () {
    // Source checks `only` first (returns false early if not in `only`), but for a
    // column that IS in `only`, it then falls through to the `except` check, so
    // `except` has the final say for any column present in both lists.
    $config = (new ExportConfiguration)->only(['title', 'slug'])->except(['slug']);

    expect($config->isColumnExportable('title'))->toBeTrue();
    expect($config->isColumnExportable('slug'))->toBeFalse();
    expect($config->isColumnExportable('other'))->toBeFalse();
});

test('column names are compared strictly', function () {
    // Loosely, "1e1" == "10": both are numeric strings.
    expect((new ExportConfiguration)->only(['10'])->isColumnExportable('1e1'))->toBeFalse();
    expect((new ExportConfiguration)->except(['10'])->isColumnExportable('1e1'))->toBeTrue();
});

test('chunk size clamps to a minimum of one', function () {
    $config = new ExportConfiguration;

    $config->chunkSize(0);
    expect($config->getChunkSize())->toBe(1);

    $config->chunkSize(-5);
    expect($config->getChunkSize())->toBe(1);

    $config->chunkSize(10);
    expect($config->getChunkSize())->toBe(10);
});

test('chunk size defaults from config and is clamped there too', function () {
    config(['datatable.export.chunk_size' => 0]);

    $config = new ExportConfiguration;

    expect($config->getChunkSize())->toBe(1);
});

test('chunk size defaults to the configured value when positive', function () {
    config(['datatable.export.chunk_size' => 250]);

    $config = new ExportConfiguration;

    expect($config->getChunkSize())->toBe(250);
});

test('async clamps the threshold to a minimum of one', function () {
    $config = new ExportConfiguration;

    $config->async(0);
    expect($config->getAsyncThreshold())->toBe(1);

    $config->async(-100);
    expect($config->getAsyncThreshold())->toBe(1);

    $config->async(500);
    expect($config->getAsyncThreshold())->toBe(500);
});

test('async threshold defaults to the config', function () {
    expect((new ExportConfiguration)->getAsyncThreshold())->toBeNull();

    config(['datatable.export.async_threshold' => '0']);
    expect((new ExportConfiguration)->getAsyncThreshold())->toBe(1);

    config(['datatable.export.async_threshold' => 5000]);
    expect((new ExportConfiguration)->getAsyncThreshold())->toBe(5000);
});

test('async null runs every export in the request', function () {
    expect((new ExportConfiguration)->async(null)->getAsyncThreshold())->toBeNull();
});

test('authorized is true by default when no callback is configured', function () {
    $config = new ExportConfiguration;

    expect($config->isAuthorized())->toBeTrue();
    expect($config->isAuthorized('anything', 'goes'))->toBeTrue();
});

dataset('authorizeResults', fn () => [
    'one' => [1, true],
    'zero' => [0, false],
    'null' => [null, false],
    'non-empty string' => ['non-empty', true],
]);

test('authorize casts the callbacks return value to bool', function (mixed $result, bool $authorized) {
    $config = (new ExportConfiguration)->authorize(fn () => $result);

    expect($config->isAuthorized())->toBe($authorized);
})->with('authorizeResults');

test('authorized passes through whatever arguments it receives to the callback', function () {
    $seen = null;
    $config = (new ExportConfiguration)->authorize(function (...$args) use (&$seen) {
        $seen = $args;

        return true;
    });

    $config->isAuthorized('user', ['role' => 'admin'], 42);

    expect($seen)->toBe(['user', ['role' => 'admin'], 42]);
});

test('mount state properties defaults to an empty array', function () {
    $config = new ExportConfiguration;

    expect($config->getMountStateProperties())->toBe([]);
});

test('with mount state stores the given properties', function () {
    $config = (new ExportConfiguration)->withMountState(['perPage' => 25, 'search' => 'foo']);

    expect($config->getMountStateProperties())->toBe(['perPage' => 25, 'search' => 'foo']);
});
