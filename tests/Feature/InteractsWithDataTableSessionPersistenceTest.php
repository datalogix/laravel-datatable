<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutPersistState;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('persist state can be disabled through config', function () {
    config(['datatable.persist_state' => false]);

    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3]]);

    Livewire::test(PostsTable::class)
        ->assertSet('dataTableStates.posts.page', 1);
});

test('persist state can be disabled per table', function () {
    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTableWithoutPersistState::class) => ['page' => 3]]);

    Livewire::test(PostsTableWithoutPersistState::class)
        ->assertSet('dataTableStates.posts.page', 1);
});

test('a table that opts out never writes to the session', function () {
    Livewire::test(PostsTableWithoutPersistState::class)
        ->set('dataTableStates.posts.page', 4);

    expect(session($this->dataTableSessionKey(PostsTableWithoutPersistState::class)))->toBeNull();
});

test('a fresh visit restores a search for zero and its page from the session', function () {
    // "Post 10", "Post 20"... "Post 110": 20 titles with a 0, two pages of 15.
    $this->createPosts(110);

    session([$this->dataTableSessionKey(PostsTable::class) => ['search' => '0', 'page' => 2]]);

    Livewire::test(PostsTable::class)
        ->assertSet('dataTableStates.posts.search', '0')
        ->assertSet('dataTableStates.posts.page', 2);
});

test('a fresh visit restores the filters from the session', function () {
    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'hello']]]);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.filters', ['slug' => 'hello']);
});

test('the url wins over the session when both carry a page', function () {
    // Both pages must stay within the paginator's valid range (40 posts / 15 per page = 3 pages), or
    // the paginator's own out-of-range clamping — unrelated to this test — would decide the outcome.
    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 2]]);

    Livewire::withQueryParams(['page' => ['posts' => 3]])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.page', 3);
});

test('a page in the session is not taken with a search from the url', function () {
    $this->createPosts(40);

    // Even the very search the session remembers, with every post on more than one page.
    session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 2, 'search' => 'Post']]);

    Livewire::withQueryParams(['search' => ['posts' => 'Post']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.search', 'Post')
        ->assertSet('dataTableStates.posts.page', 1);
});

test('a page in the session is not taken with filters from the url', function () {
    $this->createPosts(40, 'from-url');

    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['page' => 2, 'filters' => ['slug' => 'from-url']]]);

    Livewire::withQueryParams(['filters' => ['posts' => ['slug' => 'from-url']]])
        ->test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-url'])
        ->assertSet('dataTableStates.posts.page', 1);
});

test('the url wins over the session when both carry filters', function () {
    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session']]]);

    Livewire::withQueryParams(['filters' => ['posts' => ['slug' => 'from-url']]])
        ->test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-url']);
});

test('the session keeps the page shown when one past the last is clamped', function () {
    $this->createPosts(40);

    Livewire::test(PostsTable::class)
        ->call('pageDataTableTo', 'posts', 9)
        ->assertSet('dataTableStates.posts.page', 3);

    expect(session($this->dataTableSessionKey(PostsTable::class).'.page'))->toBe(3);
});

test('two components with a same named table do not share their session state', function () {
    $this->createPosts(40);

    Livewire::test(PostsTable::class)
        ->call('pageDataTableTo', 'posts', 3);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.page', 1);

    expect(session($this->dataTableSessionKey(PostsTable::class).'.page'))->toBe(3);
    expect(session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.page'))->toBe(1);
});

test('changing the per page writes it to the session', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.perPage', 30);

    expect(session($this->dataTableSessionKey(PostsTable::class).'.perPage'))->toBe(30);
});

test('changing a filter writes it to the session', function () {
    Livewire::test(PostsTableWithFilterableColumn::class)
        ->set('dataTableStates.posts.filters.slug', 'hello');

    expect(session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'))->toBe(['slug' => 'hello']);
});

test('clearing a filter in the same tab is not reverted by a stale session value', function () {
    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session']]]);

    $test = Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-session']);

    // A filter cleared to '' is how the filter input itself reports "empty" back to the state.
    $test->set('dataTableStates.posts.filters.slug', '');

    $test->assertSet('dataTableStates.posts.filters.slug', '');

    expect(session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'))->toBe(['slug' => '']);
});

test('a restored sort page and per page survive the next request', function () {
    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3, 'perPage' => 10, 'sorts' => ['title' => 'desc']]]);

    Livewire::test(PostsTable::class)
        ->assertSet('dataTableStates.posts.page', 3)
        ->call('$refresh')
        ->assertSet('dataTableStates.posts.page', 3)
        ->assertSet('dataTableStates.posts.perPage', 10)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);

    expect(array_intersect_key(session($this->dataTableSessionKey(PostsTable::class)), array_flip(['sorts', 'page', 'perPage'])))->toBe(['sorts' => ['title' => 'desc'], 'page' => 3, 'perPage' => 10]);
});

test('a saved sort on a column that is no longer sortable gives way to the default', function () {
    session([$this->dataTableSessionKey(PostsTable::class) => ['sorts' => ['slug' => 'desc']]]);

    Livewire::test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', []);
});

/**
 * @return array<string, array{array<string, mixed>}>
 */
dataset('urlStates', fn () => [
    'page' => [['page' => ['posts' => 2]]],
    'per page' => [['perPage' => ['posts' => 30]]],
    'search' => [['search' => ['posts' => 'Post']]],
    'filters' => [['filters' => ['posts' => ['slug' => 'from-url']]]],
]);

test('any state of the table in the url leaves the session out', function (array $query) {
    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['sorts' => ['title' => 'desc'], 'search' => 'remembered', 'perPage' => 10, 'page' => 3]]);

    $test = Livewire::withQueryParams($query)->test(PostsTableWithFilterableColumn::class);

    $this->assertNotSame('remembered', $test->get('dataTableStates.posts.search'));
    $this->assertNotSame(10, $test->get('dataTableStates.posts.perPage'));
})->with('urlStates');

test('an empty search in the url does not keep the session out', function () {
    $this->createPosts(40);

    session([$this->dataTableSessionKey(PostsTable::class) => ['page' => 3]]);

    Livewire::withQueryParams(['search' => ['posts' => '']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.page', 3);

    session([$this->dataTableSessionKey(FlatNamePostsTable::class, 'flatTable') => ['page' => 3]]);

    Livewire::withQueryParams(['search' => ''])
        ->test(FlatNamePostsTable::class)
        ->assertSet('dataTableStates.page', 3);
});
