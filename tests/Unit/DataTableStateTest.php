<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('an empty array gives every default', function () {
    $state = DataTableState::fromArray([]);

    expect($state->sorts)->toBe([]);
    expect($state->filters)->toBe([]);
    expect($state->search)->toBe('');
    expect($state->perPage)->toBe(15);
    expect($state->page)->toBe(1);
    expect($state->pageName)->toBe('page');
});

test('the per page defaults to the configured one however the state is built', function () {
    config(['datatable.per_page' => 30]);

    expect(DataTableState::fromArray([])->perPage)->toBe(30);
    expect((new DataTableState)->perPage)->toBe(30);
    expect((new DataTableState(perPage: 10))->perPage)->toBe(10);
});

test('it defaults sorts and filters to an empty array when not an array', function (mixed $value) {
    $state = DataTableState::fromArray([
        'sorts' => $value,
        'filters' => $value,
    ]);

    expect($state->sorts)->toBe([]);
    expect($state->filters)->toBe([]);
})->with('notAnArray');

dataset('notAnArray', fn () => [
    'a string' => ['not-an-array'],
    'an integer' => [123],
    'null' => [null],
]);

test('it clamps per page to a minimum of one', function (int $perPage) {
    expect(DataTableState::fromArray(['perPage' => $perPage])->perPage)->toBe(1);
})->with('belowOne');

test('it clamps page to a minimum of one', function (int $page) {
    expect(DataTableState::fromArray(['page' => $page])->page)->toBe(1);
})->with('belowOne');

dataset('belowOne', fn () => [
    'zero' => [0],
    'a negative number' => [-5],
]);

test('a null per page falls back to the configured one', function () {
    config(['datatable.per_page' => 30]);

    expect(DataTableState::fromArray(['perPage' => null])->perPage)->toBe(30);
});

test('a configured per page below one is clamped to one', function () {
    config(['datatable.per_page' => 0]);

    expect((new DataTableState)->perPage)->toBe(1);
});

test('to array round trips with from array', function () {
    $input = [
        'search' => 'hello',
        'sorts' => ['title' => 'asc'],
        'perPage' => 25,
        'page' => 2,
        'pageName' => 'p',
        'filters' => ['title' => 'foo'],
    ];

    $state = DataTableState::fromArray($input);

    expect($state->toArray())->toBe($input);
    expect(DataTableState::fromArray($state->toArray()))->toEqual(DataTableState::fromArray($input));
});

test('the search is cut to the configured maximum length', function () {
    config(['datatable.max_search_length' => 5]);

    expect(DataTableState::fromArray(['search' => '  héllo world  '])->search)->toBe('héllo');
});

test('a search length limit below one still keeps one character', function () {
    config(['datatable.max_search_length' => 0]);

    expect(DataTableState::fromArray(['search' => 'hello'])->search)->toBe('h');
});

test('the search length limit can be turned off', function () {
    config(['datatable.max_search_length' => null]);

    $search = str_repeat('a', 1000);

    expect(DataTableState::fromArray(['search' => $search])->search)->toBe($search);
});

test('with page returns a copy with only the page changed', function () {
    $state = DataTableState::fromArray(['search' => 'foo', 'sorts' => ['title' => 'asc'], 'perPage' => 25, 'page' => 9, 'pageName' => 'postsPage', 'filters' => ['status' => 'draft']]);

    $copy = $state->withPage(3);

    $this->assertNotSame($state, $copy);
    expect($state->page)->toBe(9);
    expect($copy->toArray())->toBe(array_replace($state->toArray(), ['page' => 3]));
});

test('with page keeps the page at least one', function () {
    expect(DataTableState::fromArray([])->withPage(0)->page)->toBe(1);
});
