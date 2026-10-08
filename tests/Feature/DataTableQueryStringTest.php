<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithQueryStringPrefix;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class DataTableQueryStringTest extends TestCase
{
    public function test_the_url_keys_are_unprefixed_by_default(): void
    {
        $this->createPosts(40);

        $test = Livewire::withQueryParams(['page' => ['posts' => 2], 'search' => ['posts' => 'Post']])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.page', 2)
            ->assertSet('dataTableStates.posts.search', 'Post');

        $this->assertSame(
            ['sort', 'perPage', 'page', 'filters', 'search'],
            array_values(array_intersect(['sort', 'perPage', 'page', 'filters', 'search'], array_column($test->effects['url'], 'as'))),
        );
    }

    public function test_a_component_prefix_gives_it_url_keys_of_its_own(): void
    {
        $this->createPosts(40);

        $test = Livewire::withQueryParams(['orders_page' => ['posts' => 2], 'page' => ['posts' => 3], 'orders_sort' => ['posts' => 'title~desc']])
            ->test(PostsTableWithQueryStringPrefix::class)
            ->assertSet('dataTableStates.posts.page', 2)
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);

        $keys = array_column($test->effects['url'], 'as');

        foreach (['orders_sort', 'orders_perPage', 'orders_page', 'orders_filters', 'orders_search'] as $key) {
            $this->assertContains($key, $keys);
        }

        $this->assertNotContains('page', $keys);
    }

    protected function createPosts(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Post::create(['title' => "Post {$i}"]);
        }
    }
}
