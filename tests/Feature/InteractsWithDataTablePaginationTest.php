<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('paging through the public method namespaces the page under the builders derived name', function () {
    $this->createPosts(11);

    $test = Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.perPage', 5);

    $test->call('pageDataTableTo', 'posts', 3);

    $test->assertSet('page', ['posts' => 3]);
    $test->assertSet('perPage', ['posts' => 5]);
});

test('paging a named table updates its own slice of the page property', function () {
    $this->createPosts(6);

    Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2)
        ->assertSet('page', ['first' => 2]);
});

test('paging one named table does not disturb the other', function () {
    $this->createPosts(20);

    $test = Livewire::test(MultiplePostsTable::class)
        ->call('pageDataTableTo', 'firstTable', 2);

    $test->call('pageDataTableTo', 'secondTable', 4);

    $test->assertSet('page', ['first' => 2, 'second' => 4]);
});

test('paging to a value below one is clamped to one', function () {
    Livewire::test(PostsTable::class)
        ->call('pageDataTableTo', 'posts', -5)
        ->assertSet('dataTableStates.posts.page', 1)
        ->assertSet('page', null);
});

test('setting the per page on the default table updates the property and resets the page', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.page', 3);

    $test->set('dataTableStates.perPage', 10);

    $test->assertSet('perPage', 10);
    $test->assertSet('dataTableStates.page', 1);
    $test->assertSet('page', null);
});

test('setting the per page on a named table updates only that tables slice', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.page', 1);

    $test->set('dataTableStates.first.perPage', 10);

    $test->assertSet('perPage', ['first' => 10]);
    $test->assertSet('dataTableStates.first.page', 1);
    expect($test->get('page'))->toBeEmpty();
});

test('an invalid per page value clears the default table property', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.perPage', 10);

    $test->set('dataTableStates.perPage', 0);

    $test->assertSet('perPage', null);
});

test('an invalid per page value clears only the named table entry', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.perPage', 10)
        ->set('dataTableStates.second.perPage', 15);

    $test->set('dataTableStates.first.perPage', 'not-a-number');

    $test->assertSet('perPage', ['second' => 15]);
});

test('an invalid page value clears the default table property', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.page', 5);

    $test->set('dataTableStates.page', 0);

    $test->assertSet('page', null);
});

test('an invalid page value clears only the named table entry', function () {
    $this->createPosts(6);

    $test = Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.first.page', 1)
        ->set('dataTableStates.second.page', 2);

    $test->set('dataTableStates.first.page', -1);

    $test->assertSet('page', ['second' => 2]);
});

test('requesting a page beyond the available total is clamped and reflected back', function () {
    $this->createPosts(3);

    $test = Livewire::withQueryParams(['page' => ['first' => 99]])
        ->test(MultiplePostsTable::class);

    // The first page is what no page in the URL means.
    $test->assertSet('dataTableStates.first.page', 1);
    expect($test->get('page'))->toBeEmpty();
});

test('a page number provided as an array in the url is honored for the derived table name', function () {
    $this->createPosts(11);

    $test = Livewire::withQueryParams(['page' => ['posts' => 2], 'perPage' => ['posts' => 5]])
        ->test(PostsTable::class);

    $test->assertSet('dataTableStates.posts.page', 2);
});

test('the per page query string round trips for a named table', function () {
    $this->createPosts(20);

    $test = Livewire::withQueryParams(['perPage' => ['first' => 10]])
        ->test(MultiplePostsTable::class);

    $test->assertSet('dataTableStates.first.perPage', 10);
});

test('a builder with an explicitly empty name paginates using the bare flat query string property', function () {
    $this->createPosts(11);

    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.perPage', 5);

    $test->call('pageDataTableTo', 'flatTable', 3);

    $test->assertSet('page', 3);
    $test->assertSet('perPage', 5);
});

test('a page size the table does not offer falls back to its default in the state and the url', function () {
    Livewire::withQueryParams(['perPage' => ['posts' => 999]])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.perPage', 15)
        ->assertSet('perPage', ['posts' => 15]);
});

test('an offered page size from the url is kept', function () {
    Livewire::withQueryParams(['perPage' => ['posts' => 30]])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.perPage', 30)
        ->assertSet('perPage', ['posts' => 30]);
});

test('going back to a url without the page or per page puts the defaults back', function () {
    $this->createPosts(40);

    Livewire::test(PostsTable::class)
        ->call('pageDataTableTo', 'posts', 2)
        ->set('dataTableStates.posts.perPage', 30)
        // What Livewire does on Back: the URL-bound properties get the values the earlier URL had.
        ->set('perPage')
        ->assertSet('dataTableStates.posts.perPage', 15)
        ->set('page', ['posts' => 2])
        ->assertSet('dataTableStates.posts.page', 2)
        ->set('page')
        ->assertSet('dataTableStates.posts.page', 1);
});
