<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('setting the bare search key syncs a flat search property', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.search', 'hello')
        ->assertSet('search', 'hello');
});

test('setting the search for a named table syncs only that slice', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.search', 'hello')
        ->assertSet('search', ['first' => 'hello']);
});

test('searching one named table does not affect the other', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.search', 'foo');

    $test->set('dataTableStates.second.search', 'bar');

    $test->assertSet('search', ['first' => 'foo', 'second' => 'bar']);
});

test('clearing the bare search value clears the flat property', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.search', 'hello');

    $test->set('dataTableStates.search', '');

    $test->assertSet('search', null);
});

test('clearing the named search value removes only that entry', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.search', 'foo')
        ->set('dataTableStates.second.search', 'bar');

    $test->set('dataTableStates.first.search', '');

    $test->assertSet('search', ['second' => 'bar']);
});

test('a search term provided through the url round trips for a named table', function () {
    $test = Livewire::withQueryParams(['search' => ['first' => 'hello']])
        ->test(MultiplePostsTable::class);

    $test->assertSet('dataTableStates.first.search', 'hello');
});

test('a search term provided through the url round trips for the derived table name', function () {
    $test = Livewire::withQueryParams(['search' => ['posts' => 'hello']])
        ->test(PostsTable::class);

    $test->assertSet('dataTableStates.posts.search', 'hello');
});

test('updating the search resets the named tables page', function () {
    $this->createPosts(6);

    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.page', 2);

    $test->assertSet('page', ['first' => 2]);

    $test->set('dataTableStates.first.search', 'hello');

    $test->assertSet('dataTableStates.first.page', 1);
    $test->assertSet('page', []);
});

test('going back to a url without the search clears it from the table', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.search', 'foo')
        ->set('dataTableStates.second.search', 'bar')
        // What Livewire does on Back: the URL-bound property gets the value the earlier URL had.
        ->set('search', ['second' => 'bar'])
        ->assertSet('dataTableStates.first.search', '')
        ->assertSet('dataTableStates.second.search', 'bar')
        ->set('search')
        ->assertSet('dataTableStates.second.search', '');
});

test('going back also reaches a table whose state is kept flat', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.search', 'hello')
        ->set('search')
        ->assertSet('dataTableStates.search', '')
        ->set('search', 'again')
        ->assertSet('dataTableStates.search', 'again');
});

test('a search longer than the limit is cut in the state the url and the session', function () {
    config(['datatable.max_search_length' => 5]);

    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.search', 'abcdefghij')
        ->assertSet('dataTableStates.posts.search', 'abcde')
        ->assertSet('search', ['posts' => 'abcde']);

    expect(session($this->dataTableSessionKey(PostsTable::class).'.search'))->toBe('abcde');
});

test('a url search longer than the limit is cut in the url too', function () {
    config(['datatable.max_search_length' => 5]);

    Livewire::withQueryParams(['search' => 'abcdefghij'])
        ->test(FlatNamePostsTable::class)
        ->assertSet('dataTableStates.search', 'abcde')
        ->assertSet('search', 'abcde');
});
