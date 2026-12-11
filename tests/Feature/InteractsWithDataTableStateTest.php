<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('replacing the whole states array at once syncs every derived property for the bare table', function () {
    // Enough rows found for a fourth page, or the paginator would bring the page back to the last one.
    for ($i = 1; $i <= 40; $i++) {
        Post::create(['title' => "hello {$i}"]);
    }

    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates', [
            'search' => 'hello',
            'perPage' => 10,
            'page' => 4,
            'filters' => ['slug' => ['a']],
        ]);

    $test->assertSet('search', 'hello');
    $test->assertSet('perPage', 10);
    $test->assertSet('filters', ['slug' => ['a']]);

    // A page that comes along with the rest is the page: the other fields don't reset it.
    $test->assertSet('dataTableStates.page', 4);
    $test->assertSet('page', 4);
});

test('replacing the whole state without a page starts over from the first one', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.page', 3)
        ->set('dataTableStates', ['search' => 'hello', 'perPage' => 10, 'filters' => []])
        ->assertSet('dataTableStates.page', 1)
        ->assertSet('page', null);
});

test('setting the sorts through the state syncs the query string', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.sorts', ['title' => 'desc'])
        ->assertSet('sort', ['posts' => 'title~desc']);
});

test('replacing a named tables whole state syncs its query string properties', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts', ['sorts' => [], 'page' => 3, 'perPage' => 30, 'search' => 'hello', 'filters' => []])
        ->assertSet('search', ['posts' => 'hello'])
        ->assertSet('perPage', ['posts' => 30])
        ->assertSet('dataTableStates.posts.page', 1);
});

test('replacing the whole states array syncs each named table in it', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates', ['posts' => ['sorts' => [], 'page' => 1, 'perPage' => 15, 'search' => 'hello', 'filters' => []]])
        ->assertSet('search', ['posts' => 'hello']);
});

test('combining search sort page and filters produces a single consistent resolved state', function () {
    for ($i = 1; $i <= 20; $i++) {
        Post::create(['title' => "Post {$i}", 'slug' => $i % 2 === 0 ? 'even' : 'odd']);
    }

    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.perPage', 5)
        ->call('sortDataTableBy', 'firstTable', 'title')
        ->set('dataTableStates.first.search', 'Post')
        ->set('dataTableStates.first.filters.slug', ['even']);

    $test->call('pageDataTableTo', 'firstTable', 2);

    $test->assertSet('perPage', ['first' => 5]);
    $test->assertSet('sort', ['first' => 'title~asc']);
    $test->assertSet('search', ['first' => 'Post']);
    $test->assertSet('filters', ['first' => ['slug' => ['even']]]);
    $test->assertSet('page', ['first' => 2]);
});

test('the search and filters keys exist before the first interaction for the bare table', function () {
    $data = Livewire::test(FlatNamePostsTable::class)->get('dataTableStates');

    expect($data['search'])->toBe('');
    expect($data['filters'])->toBe([]);
});

test('the search and filters keys are seeded under each builder name', function () {
    $data = Livewire::test(MultiplePostsTable::class)->get('dataTableStates');

    foreach (['first', 'second'] as $name) {
        expect($data[$name]['search'])->toBe('');
        expect($data[$name]['filters'])->toBe([]);
    }
});

test('the loading overlay only watches discrete actions and leaves typed inputs to their own spinner', function () {
    Livewire::test(PostsTable::class)
        ->assertSeeHtml('wire:loading.flex.delay.short')
        ->assertSeeHtml('wire:target="dataTableStates.posts.page,dataTableStates.posts.perPage"');

    Livewire::test(FlatNamePostsTable::class)
        ->assertSeeHtml('wire:target="dataTableStates.page,dataTableStates.perPage"');
});

test('the loading overlay for actions only reacts to its own tables calls', function () {
    $html = Livewire::test(MultiplePostsTable::class)->html();

    // Each table intercepts the shared methods and keeps only the calls whose first argument is its key.
    expect(substr_count($html, '$wire.$intercept('))->toBe(2);
    $this->assertStringContainsString("action.params[0] !== 'firstTable'", $html);
    $this->assertStringContainsString("action.params[0] !== 'secondTable'", $html);
    $this->assertStringContainsString('\\u0022runDataTableAction\\u0022,\\u0022runDataTableBulkAction\\u0022', $html);
});

test('a non array bulk update with no key is a no op', function () {
    // This hook is only ever invoked by Livewire with an array $value when
    // $key is null (a full replacement of the dataTableStates property).
    // We call it directly to exercise the otherwise-unreachable defensive
    // branch that guards against a non-array value in that shape.
    $test = Livewire::test(PostsTable::class);
    $before = $test->instance()->dataTableStates;

    $test->instance()->updatedDataTableStates('not-an-array', null);

    expect($test->instance()->dataTableStates)->toBe($before);
});

test('a builder with an explicitly empty name stores its resolved state flatly', function () {
    // resolveDataTableState() stores the resolved state back onto
    // dataTableStates under the builder's name when it is truthy, or
    // flatly (replacing the whole array) when it is falsy.
    $test = Livewire::test(FlatNamePostsTable::class);

    expect(array_keys($test->get('dataTableStates')))->toBe(['sorts', 'page', 'perPage', 'search', 'filters']);
});

test('updating a filter resets only the owning tables page', function () {
    $this->createPosts(20);

    $test = Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2)
        ->call('pageDataTableTo', 'secondTable', 3);

    $test->set('dataTableStates.first.filters.slug', ['a']);

    $test->assertSet('dataTableStates.first.page', 1);
    $test->assertSet('page', ['second' => 3]);
});

test('setting one sort of a table without a name syncs the url', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.sorts.title', 'desc')
        ->assertSet('sort', 'title~desc');
});

test('setting one sort of a named table syncs the url', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.sorts.title', 'desc')
        ->assertSet('sort', ['first' => 'title~desc']);
});

test('a new search that still finds several pages starts on the first', function () {
    $this->createPosts(12);

    Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2)
        ->set('dataTableStates.first.search', 'Post')
        ->assertSet('dataTableStates.first.page', 1)
        ->assertSet('page', []);
});

test('replacing all filters of a named table starts on the first page', function () {
    $this->createPosts(12, 'first-slug');

    Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2)
        ->set('dataTableStates.first.filters', ['slug' => 'first-slug'])
        ->assertSet('dataTableStates.first.page', 1);
});

test('a new sort keeps the page', function () {
    $this->createPosts(12);

    Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2)
        ->set('dataTableStates.first.sorts', ['title' => 'desc'])
        ->assertSet('dataTableStates.first.page', 2)
        ->call('sortDataTableBy', 'firstTable', 'slug')
        ->assertSet('dataTableStates.first.page', 2);
});
