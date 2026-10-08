<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class InteractsWithDataTableSearchTest extends TestCase
{
    public function test_setting_the_bare_search_key_syncs_a_flat_search_property(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.search', 'hello')
            ->assertSet('search', 'hello');
    }

    public function test_setting_the_search_for_a_named_table_syncs_only_that_slice(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.search', 'hello')
            ->assertSet('search', ['first' => 'hello']);
    }

    public function test_searching_one_named_table_does_not_affect_the_other(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.search', 'foo');

        $test->set('dataTableStates.second.search', 'bar');

        $test->assertSet('search', ['first' => 'foo', 'second' => 'bar']);
    }

    public function test_clearing_the_bare_search_value_clears_the_flat_property(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.search', 'hello');

        $test->set('dataTableStates.search', '');

        $test->assertSet('search', null);
    }

    public function test_clearing_the_named_search_value_removes_only_that_entry(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.search', 'foo')
            ->set('dataTableStates.second.search', 'bar');

        $test->set('dataTableStates.first.search', '');

        $test->assertSet('search', ['second' => 'bar']);
    }

    public function test_a_search_term_provided_through_the_url_round_trips_for_a_named_table(): void
    {
        $test = Livewire::withQueryParams(['search' => ['first' => 'hello']])
            ->test(MultiplePostsTable::class);

        $test->assertSet('search', ['first' => 'hello']);
    }

    public function test_a_search_term_provided_through_the_url_round_trips_for_the_derived_table_name(): void
    {
        $test = Livewire::withQueryParams(['search' => ['posts' => 'hello']])
            ->test(PostsTable::class);

        $test->assertSet('search', ['posts' => 'hello']);
    }

    public function test_a_builder_with_an_explicitly_empty_name_resolves_its_search_from_the_bare_flat_property(): void
    {
        // Mounting alone already exercises the bare/flat read branch with no
        // search set yet (a builder with a truthy name never takes this path).
        $test = Livewire::test(FlatNamePostsTable::class);

        $test->set('dataTableStates.search', 'hello');

        $test->assertSet('search', 'hello');
    }

    public function test_updating_the_search_resets_the_named_tables_page(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            Post::create(['title' => "Post {$i}"]);
        }

        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.page', 2);

        $test->assertSet('page', ['first' => 2]);

        $test->set('dataTableStates.first.search', 'hello');

        $test->assertSet('dataTableStates.first.page', 1);
        $test->assertSet('page', []);
    }

    public function test_going_back_to_a_url_without_the_search_clears_it_from_the_table(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.search', 'foo')
            ->set('dataTableStates.second.search', 'bar')
            // What Livewire does on Back: the URL-bound property gets the value the earlier URL had.
            ->set('search', ['second' => 'bar'])
            ->assertSet('dataTableStates.first.search', '')
            ->assertSet('dataTableStates.second.search', 'bar')
            ->set('search', null)
            ->assertSet('dataTableStates.second.search', '');
    }

    public function test_going_back_also_reaches_a_table_whose_state_is_kept_flat(): void
    {
        Livewire::test(FlatNamePostsTable::class)
            ->set('dataTableStates.search', 'hello')
            ->set('search', null)
            ->assertSet('dataTableStates.search', '')
            ->set('search', 'again')
            ->assertSet('dataTableStates.search', 'again');
    }
}
