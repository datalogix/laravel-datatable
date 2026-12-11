<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

test('an empty array value applies no filter', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();
    $state = DataTableState::fromArray(['filters' => ['slug' => []]]);

    $query = Post::query();
    $filter->apply($query, $state);

    expect($query->getBindings())->toBe([]);
});

test('a value the select never offered applies no filter', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();

    $query = Post::query();
    $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => 'z']]));

    expect($query->getBindings())->toBe([]);
});

test('only offered values of an array reach the where in', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();

    $query = Post::query();
    $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['a', 'z', 'b']]]));

    expect($query->getBindings())->toBe(['a', 'b']);
});

test('numeric option keys match the strings the browser sends', function () {
    $filter = SelectFilter::make('is_admin')->options([0 => 'No', 1 => 'Yes'])->multiple();

    $query = Post::query();
    $filter->apply($query, DataTableState::fromArray(['filters' => ['is_admin' => '1']]));

    expect($query->getBindings())->toBe(['1']);
});

test('grouped options are offered values too', function () {
    $filter = SelectFilter::make('slug')->options(['Drafts' => ['a' => 'A'], 'Published' => ['b' => 'B']])->multiple();

    $query = Post::query();
    $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['b', 'Drafts']]]));

    expect($query->getBindings())->toBe(['b']);
});

test('a non scalar value applies no filter', function () {
    $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();

    $query = Post::query();
    $filter->apply($query, new DataTableState(filters: ['slug' => new \stdClass]));

    expect($query->getBindings())->toBe([]);
});

test('a query callback only receives offered values', function () {
    $received = 'not called';
    $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple()->queryUsing(function ($query, $value) use (&$received) {
        $received = $value;
    });

    $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['slug' => 'z']]));
    expect($received)->toBe('not called');

    $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['slug' => 'a']]));
    expect($received)->toBe('a');
});
