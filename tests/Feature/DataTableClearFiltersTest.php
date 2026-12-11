<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefaultSort;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Js;
use Livewire\Livewire;

uses(TestCase::class);

test('no clear filters button at the default state', function () {
    Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertDontSeeHtml('tooltip="Clear filters"');
});

test('a table with no other settings still offers clear filters once a filter is set', function () {
    config(['datatable.toggleable_columns' => false, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.pinnable_columns' => false]);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->set('dataTableStates.posts.filters.slug', 'hello')
        ->assertSeeHtml('tooltip="Clear filters"')
        ->assertSeeHtml('wire:click="resetDataTableState('.Js::from('posts').')"');
});

test('clear filters does not depend on the settings menu being present', function () {
    config(['datatable.toggleable_columns' => false, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.pinnable_columns' => false]);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->set('dataTableStates.posts.filters.slug', 'hello')
        ->assertSeeHtml('tooltip="Clear filters"')
        ->assertDontSeeHtml('wire:target="openDataTableExport');
});

test('clear filters puts the filter page and per page back to their defaults', function () {
    Livewire::test(PostsTableWithFilterableColumn::class)
        ->set('dataTableStates.posts.filters.slug', 'hello')
        ->call('pageDataTableTo', 'posts', 2)
        ->set('dataTableStates.posts.perPage', 30)
        ->call('resetDataTableState', 'posts')
        ->assertSet('dataTableStates.posts.filters', [])
        ->assertSet('dataTableStates.posts.page', 1)
        ->assertSet('dataTableStates.posts.perPage', 15)
        // The defaults are what the URL means without them, so the reset leaves none behind.
        ->assertSet('filters', [])
        ->assertSet('page', [])
        ->assertSet('perPage', []);
});

test('clear filters also puts the sort and search back and leaves the url without them', function () {
    $this->createPosts(40);

    Livewire::test(PostsTableWithDefaultSort::class)
        ->call('sortDataTableBy', 'posts', 'slug')
        ->set('dataTableStates.posts.search', 'Post')
        ->call('pageDataTableTo', 'posts', 2)
        ->call('resetDataTableState', 'posts')
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc'])
        ->assertSet('dataTableStates.posts.search', '')
        ->assertSet('dataTableStates.posts.page', 1)
        ->assertSet('sort', [])
        ->assertSet('search', [])
        ->assertSet('page', []);
});

test('clearing filters also overwrites the stale session value on the next resolve', function () {
    session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session'], 'page' => 3]]);

    // First render restores from the session (nothing set yet in this tab).
    $test = Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-session']);

    $test->call('resetDataTableState', 'posts');

    // A render right after resetDataTableState() is what writes the cleared state to the
    // session (resolveDataTableState() runs on every render); Livewire::test triggers one per call.
    expect(session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'))->toBe([]);
    expect(session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.page'))->toBe(1);
});

test('clear filters works on a table with an explicitly empty name', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.filters.slug', 'flat-slug')
        ->call('resetDataTableState', 'flatTable')
        ->assertSet('dataTableStates.filters', [])
        ->assertSet('dataTableStates.page', 1)
        ->assertSet('dataTableStates.perPage', 5);
});

test('a table at its default state offers neither clear filters nor reset columns', function () {
    // PostsTable is exportable/importable, so the "..." menu itself still renders regardless — this
    // only checks the two items that are gated on column-layout/state, not the menu's own presence.
    config(['datatable.toggleable_columns' => false, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.pinnable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertDontSeeHtml('tooltip="Clear filters"')
        ->assertDontSeeHtml('label="Reset columns"');
});
