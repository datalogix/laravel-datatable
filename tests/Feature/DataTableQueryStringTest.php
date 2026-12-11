<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithQueryStringPrefix;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class);

test('the url keys are unprefixed by default', function () {
    $this->createPosts(40);

    $test = Livewire::withQueryParams(['page' => ['posts' => 2], 'search' => ['posts' => 'Post']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.page', 2)
        ->assertSet('dataTableStates.posts.search', 'Post');

    expect(array_values(array_intersect(['sort', 'perPage', 'page', 'filters', 'search'], array_column($test->effects['url'], 'as'))))->toBe(['sort', 'perPage', 'page', 'filters', 'search']);
});

test('a component prefix gives it url keys of its own', function () {
    $this->createPosts(40);

    $test = Livewire::withQueryParams(['orders_page' => ['posts' => 2], 'page' => ['posts' => 3], 'orders_sort' => ['posts' => 'title~desc']])
        ->test(PostsTableWithQueryStringPrefix::class)
        ->assertSet('dataTableStates.posts.page', 2)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);

    $keys = array_column($test->effects['url'], 'as');

    foreach (['orders_sort', 'orders_perPage', 'orders_page', 'orders_filters', 'orders_search'] as $key) {
        expect($keys)->toContain($key);
    }

    expect($keys)->not->toContain('page');
});
