<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class InteractsWithDataTablePaginationTest extends TestCase
{
    public function test_paging_through_the_public_method_namespaces_the_page_under_the_builders_derived_name(): void
    {
        $this->createPosts(11);

        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.posts.perPage', 5);

        $test->call('pageNamedDataTableBy', 'posts', 3);

        $test->assertSet('page', ['posts' => 3]);
        $test->assertSet('perPage', ['posts' => 5]);
    }

    public function test_paging_a_named_table_updates_its_own_slice_of_the_page_property(): void
    {
        $this->createPosts(6);

        Livewire::test(MultiplePostsTable::class)
            ->call('pageNamedDataTableBy', 'firstTable', 2)
            ->assertSet('page', ['first' => 2]);
    }

    public function test_paging_one_named_table_does_not_disturb_the_other(): void
    {
        $this->createPosts(20);

        $test = Livewire::test(MultiplePostsTable::class)
            ->call('pageNamedDataTableBy', 'firstTable', 2);

        $test->call('pageNamedDataTableBy', 'secondTable', 4);

        $test->assertSet('page', ['first' => 2, 'second' => 4]);
    }

    public function test_paging_to_a_value_below_one_is_clamped_to_one(): void
    {
        Livewire::test(PostsTable::class)
            ->call('pageNamedDataTableBy', 'posts', -5)
            ->assertSet('dataTableStates.posts.page', 1)
            ->assertSet('page', null);
    }

    public function test_setting_the_per_page_on_the_default_table_updates_the_property_and_resets_the_page(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.page', 3);

        $test->set('dataTableStates.perPage', 30);

        $test->assertSet('perPage', 30);
        $test->assertSet('dataTableStates.page', 1);
        $test->assertSet('page', null);
    }

    public function test_setting_the_per_page_on_a_named_table_updates_only_that_tables_slice(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.page', 1);

        $test->set('dataTableStates.first.perPage', 10);

        $test->assertSet('perPage', ['first' => 10]);
        $test->assertSet('dataTableStates.first.page', 1);
        $this->assertEmpty($test->get('page'));
    }

    public function test_an_invalid_per_page_value_clears_the_default_table_property(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.perPage', 30);

        $test->set('dataTableStates.perPage', 0);

        $test->assertSet('perPage', null);
    }

    public function test_an_invalid_per_page_value_clears_only_the_named_table_entry(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.perPage', 10)
            ->set('dataTableStates.second.perPage', 15);

        $test->set('dataTableStates.first.perPage', 'not-a-number');

        $test->assertSet('perPage', ['second' => 15]);
    }

    public function test_an_invalid_page_value_clears_the_default_table_property(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.page', 5);

        $test->set('dataTableStates.page', 0);

        $test->assertSet('page', null);
    }

    public function test_an_invalid_page_value_clears_only_the_named_table_entry(): void
    {
        $this->createPosts(6);

        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.page', 1)
            ->set('dataTableStates.second.page', 2);

        $test->set('dataTableStates.first.page', -1);

        $test->assertSet('page', ['second' => 2]);
    }

    public function test_requesting_a_page_beyond_the_available_total_is_clamped_and_reflected_back(): void
    {
        $this->createPosts(3);

        $test = Livewire::withQueryParams(['page' => ['first' => 99]])
            ->test(MultiplePostsTable::class);

        // The first page is what no page in the URL means.
        $test->assertSet('dataTableStates.first.page', 1);
        $this->assertEmpty($test->get('page'));
    }

    public function test_a_page_number_provided_as_an_array_in_the_url_is_honored_for_the_derived_table_name(): void
    {
        $this->createPosts(11);

        $test = Livewire::withQueryParams(['page' => ['posts' => 2], 'perPage' => ['posts' => 5]])
            ->test(PostsTable::class);

        $test->assertSet('page', ['posts' => 2]);
    }

    public function test_the_per_page_query_string_round_trips_for_a_named_table(): void
    {
        $this->createPosts(20);

        $test = Livewire::withQueryParams(['perPage' => ['first' => 10]])
            ->test(MultiplePostsTable::class);

        $test->assertSet('perPage', ['first' => 10]);
    }

    public function test_a_builder_with_an_explicitly_empty_name_paginates_using_the_bare_flat_query_string_property(): void
    {
        $this->createPosts(11);

        $test = Livewire::test(FlatNamePostsTable::class)
            ->set('dataTableStates.perPage', 5);

        $test->call('pageNamedDataTableBy', 'flatTable', 3);

        $test->assertSet('page', 3);
        $test->assertSet('perPage', 5);
    }

    public function test_a_page_size_the_table_does_not_offer_falls_back_to_its_default_in_the_state_and_the_url(): void
    {
        Livewire::withQueryParams(['perPage' => ['posts' => 999]])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.perPage', 15)
            ->assertSet('perPage', ['posts' => 15]);
    }

    public function test_an_offered_page_size_from_the_url_is_kept(): void
    {
        Livewire::withQueryParams(['perPage' => ['posts' => 30]])
            ->test(PostsTable::class)
            ->assertSet('dataTableStates.posts.perPage', 30)
            ->assertSet('perPage', ['posts' => 30]);
    }

    protected function createPosts(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Post::create(['title' => "Post {$i}"]);
        }
    }

    public function test_the_pagination_reads_as_a_page_of_pages_and_a_page_size_never_as_a_range_of_rows(): void
    {
        app()->setLocale('pt_BR');

        foreach (range(1, 40) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        $text = preg_replace('/\s+/', ' ', strip_tags(Livewire::test(PostsTable::class)->html()));

        $this->assertStringContainsString('Página', $text);
        $this->assertStringContainsString('de 3 · ', $text);
        $this->assertStringContainsString('por página · 40 resultados', $text);
        $this->assertStringNotContainsString('Mostrando', $text);
    }

    public function test_going_back_to_a_url_without_the_page_or_per_page_puts_the_defaults_back(): void
    {
        $this->createPosts(40);

        Livewire::test(PostsTable::class)
            ->call('pageNamedDataTableBy', 'posts', 2)
            ->set('dataTableStates.posts.perPage', 30)
            // What Livewire does on Back: the URL-bound properties get the values the earlier URL had.
            ->set('perPage', null)
            ->assertSet('dataTableStates.posts.perPage', 15)
            ->set('page', ['posts' => 2])
            ->assertSet('dataTableStates.posts.page', 2)
            ->set('page', null)
            ->assertSet('dataTableStates.posts.page', 1);
    }
}
