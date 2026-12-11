<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ColumnMapping;

test('it only maps to allowed fields', function () {
    $mapping = new ColumnMapping(
        mapping: ['Name' => 'title', 'Is Admin' => 'is_admin'],
        allowedFields: ['title'],
    );

    $mapped = $mapping->mapRow(['Name' => 'Hello', 'Is Admin' => '1']);

    expect($mapped)->toBe(['title' => 'Hello']);
    expect($mapping->mappedFields())->toBe(['title']);
});

test('it ignores fields when nothing is registered', function () {
    $mapping = new ColumnMapping(
        mapping: ['Name' => 'title'],
        allowedFields: [],
    );

    expect($mapping->mapRow(['Name' => 'Hello']))->toBe([]);
    expect($mapping->mappedFields())->toBe([]);
});

test('it treats ignore as no mapping', function () {
    $mapping = new ColumnMapping(
        mapping: ['Name' => ''],
        allowedFields: ['title', ''],
    );

    expect($mapping->fieldFor('Name'))->toBeNull();
});

dataset('targetsOutsideTheAllowlistProvider', fn () => [
    'different case' => ['Title'],
    'leading space' => [' title'],
    'trailing space' => ['title '],
    'boolean true' => [true],
    'integer zero' => [0],
]);

test('a target only matches an allowed field exactly', function (mixed $target) {
    $mapping = new ColumnMapping(
        mapping: ['Name' => $target],
        allowedFields: ['title', '0'],
    );

    expect($mapping->fieldFor('Name'))->toBeNull();
    expect($mapping->mapRow(['Name' => 'Hello']))->toBe([]);
})->with('targetsOutsideTheAllowlistProvider');

test('columns left unmatched are not reported as duplicates', function () {
    $mapping = new ColumnMapping(
        mapping: ['Notes' => '', 'Extra' => '', 'Admin' => 'is_admin', 'Role' => 'is_admin'],
        allowedFields: ['title'],
    );

    expect($mapping->duplicateTargets())->toBe([]);
});

test('a field mapped once is not a duplicate', function () {
    $mapping = new ColumnMapping(
        mapping: ['First' => 'title', 'Second' => 'title', 'Slug' => 'slug'],
        allowedFields: ['title', 'slug'],
    );

    expect($mapping->duplicateTargets())->toBe(['title']);
});

test('mapped fields are unique and reindexed', function () {
    $mapping = new ColumnMapping(
        mapping: ['Admin' => 'is_admin', 'First' => 'title', 'Second' => 'title'],
        allowedFields: ['title'],
    );

    expect($mapping->mappedFields())->toBe(['title']);
});

test('it handles purely numeric looking headers as strings', function () {
    // PHP normalizes numeric string array keys to integers, so a header row
    // like ["1", "2"] (e.g. from a spreadsheet with numeric-looking column
    // names) ends up with int keys in $mapping. fieldFor()/mapRow() must
    // still resolve them correctly when looked up as strings.
    $mapping = new ColumnMapping(
        mapping: ['1' => 'title', '2' => 'is_admin'],
        allowedFields: ['title', 'is_admin'],
    );

    expect($mapping->fieldFor('1'))->toBe('title');
    expect($mapping->mappedFields())->toBe(['title', 'is_admin']);

    $mapped = $mapping->mapRow(['1' => 'Hello', '2' => '1']);

    expect($mapped)->toBe(['title' => 'Hello', 'is_admin' => '1']);
});
