<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('setting a filter on the default table syncs it to the query string property', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.filters.slug', ['a', 'b'])
        ->assertSet('filters', ['slug' => ['a', 'b']]);
});

test('setting a filter on a named table syncs it under its name', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.filters.slug', ['first-slug'])
        ->assertSet('filters', ['first' => ['slug' => ['first-slug']]]);
});

test('setting a filter on one named table does not affect the other', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.filters.slug', ['first-slug']);

    $test->set('dataTableStates.second.filters.slug', ['second-slug']);

    $test->assertSet('filters', [
        'first' => ['slug' => ['first-slug']],
        'second' => ['slug' => ['second-slug']],
    ]);
});

test('clearing the filter value removes it from the default table query string property', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.filters.slug', ['a']);

    $test->set('dataTableStates.filters', []);

    $test->assertSet('filters', null);
});

test('clearing the filter value removes only that named table entry', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.filters.slug', ['first-slug'])
        ->set('dataTableStates.second.filters.slug', ['second-slug']);

    $test->set('dataTableStates.first.filters', []);

    $test->assertSet('filters', ['second' => ['slug' => ['second-slug']]]);
});

test('a filter cleared to empty values leaves the query string', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.filters.slug', ['first-slug'])
        ->set('dataTableStates.second.filters.slug', ['second-slug'])
        ->set('dataTableStates.first.filters', ['slug' => '', 'price' => ['from' => '', 'to' => '']])
        ->assertSet('filters', ['second' => ['slug' => ['second-slug']]])
        ->set('dataTableStates.second.filters', ['slug' => ['', 'kept'], 'price' => ['from' => '5', 'to' => '']])
        ->assertSet('filters', ['second' => ['slug' => ['kept'], 'price' => ['from' => '5']]]);
});

test('a builder with an explicitly empty name resolves its filters from the bare flat property', function () {
    // A builder with a truthy name (auto-derived or explicit) never reads
    // the bare/flat filters property; only an explicitly empty name does.
    Livewire::withQueryParams(['filters' => ['slug' => ['flat-slug']]])
        ->test(FlatNamePostsTable::class)
        ->assertSet('dataTableStates.filters', ['slug' => ['flat-slug']]);
});

test('a filter value provided through the url is reflected in the resolved state for the default table', function () {
    $test = Livewire::withQueryParams(['filters' => ['posts' => ['slug' => 'from-url']]])
        ->test(PostsTableWithFilterableColumn::class);

    $test->assertSet('dataTableStates.posts.filters', ['slug' => 'from-url']);
});

test('a filter value provided through the url is reflected for a named table', function () {
    $test = Livewire::withQueryParams(['filters' => ['first' => ['slug' => ['first-slug']]]])
        ->test(MultiplePostsTable::class);

    $test->assertSet('dataTableStates.first.filters', ['slug' => ['first-slug']]);
});

test('going back to a url without the filters clears them from the table', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.filters.slug', 'first-slug')
        ->set('filters')
        ->assertSet('dataTableStates.first.filters', [])
        ->set('filters', ['first' => ['slug' => 'first-slug']])
        ->assertSet('dataTableStates.first.filters', ['slug' => 'first-slug']);
});
