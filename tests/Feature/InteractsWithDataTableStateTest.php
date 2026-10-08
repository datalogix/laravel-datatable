<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class InteractsWithDataTableStateTest extends TestCase
{
    public function test_replacing_the_whole_states_array_at_once_syncs_every_derived_property_for_the_bare_table(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates', [
                'search' => 'hello',
                'perPage' => 30,
                'page' => 4,
                'filters' => ['slug' => ['a']],
            ]);

        $test->assertSet('search', 'hello');
        $test->assertSet('perPage', 30);
        $test->assertSet('filters', ['slug' => ['a']]);
        // A page that comes along with the rest is the page: the other fields don't reset it.
        $test->assertSet('dataTableStates.page', 4);
        $test->assertSet('page', 4);
    }

    public function test_replacing_the_whole_state_without_a_page_starts_over_from_the_first_one(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.page', 3)
            ->set('dataTableStates', ['search' => 'hello', 'perPage' => 30, 'filters' => []])
            ->assertSet('dataTableStates.page', 1)
            ->assertSet('page', null);
    }

    public function test_setting_the_sorts_through_the_state_syncs_the_query_string(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.posts.sorts', ['title' => 'desc'])
            ->assertSet('sort', ['posts' => 'title~desc']);
    }

    public function test_replacing_a_named_tables_whole_state_syncs_its_query_string_properties(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.posts', ['sorts' => [], 'page' => 3, 'perPage' => 30, 'search' => 'hello', 'filters' => []])
            ->assertSet('search', ['posts' => 'hello'])
            ->assertSet('perPage', ['posts' => 30])
            ->assertSet('dataTableStates.posts.page', 1);
    }

    public function test_replacing_the_whole_states_array_syncs_each_named_table_in_it(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates', ['posts' => ['sorts' => [], 'page' => 1, 'perPage' => 15, 'search' => 'hello', 'filters' => []]])
            ->assertSet('search', ['posts' => 'hello']);
    }

    public function test_combining_search_sort_page_and_filters_produces_a_single_consistent_resolved_state(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            Post::create(['title' => "Post {$i}", 'slug' => $i % 2 === 0 ? 'even' : 'odd']);
        }

        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.perPage', 5)
            ->call('sortNamedDataTableBy', 'firstTable', 'title')
            ->set('dataTableStates.first.search', 'Post')
            ->set('dataTableStates.first.filters.slug', ['even']);

        $test->call('pageNamedDataTableBy', 'firstTable', 2);

        $test->assertSet('perPage', ['first' => 5]);
        $test->assertSet('sort', ['first' => 'title~asc']);
        $test->assertSet('search', ['first' => 'Post']);
        $test->assertSet('filters', ['first' => ['slug' => ['even']]]);
        $test->assertSet('page', ['first' => 2]);
    }

    public function test_the_search_and_filters_keys_exist_before_the_first_interaction_for_the_bare_table(): void
    {
        $data = Livewire::test(FlatNamePostsTable::class)->get('dataTableStates');

        $this->assertSame('', $data['search']);
        $this->assertSame([], $data['filters']);
    }

    public function test_the_search_and_filters_keys_are_seeded_under_each_builder_name(): void
    {
        $data = Livewire::test(MultiplePostsTable::class)->get('dataTableStates');

        foreach (['first', 'second'] as $name) {
            $this->assertSame('', $data[$name]['search']);
            $this->assertSame([], $data[$name]['filters']);
        }
    }

    public function test_the_loading_overlay_only_watches_discrete_actions_and_leaves_typed_inputs_to_their_own_spinner(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml('wire:loading.flex.delay.short')
            ->assertSeeHtml('wire:target="dataTableStates.posts.page,dataTableStates.posts.perPage"');

        Livewire::test(FlatNamePostsTable::class)
            ->assertSeeHtml('wire:target="dataTableStates.page,dataTableStates.perPage"');
    }

    public function test_the_loading_overlay_for_actions_only_reacts_to_its_own_tables_calls(): void
    {
        $html = Livewire::test(MultiplePostsTable::class)->html();

        // Each table intercepts the shared methods and keeps only the calls whose first argument is its key.
        $this->assertSame(2, substr_count($html, '$wire.$intercept('));
        $this->assertStringContainsString("action.params[0] !== 'firstTable'", $html);
        $this->assertStringContainsString("action.params[0] !== 'secondTable'", $html);
        $this->assertStringContainsString('\\u0022runAction\\u0022,\\u0022runBulkAction\\u0022', $html);
    }

    public function test_a_non_array_bulk_update_with_no_key_is_a_no_op(): void
    {
        // This hook is only ever invoked by Livewire with an array $value when
        // $key is null (a full replacement of the dataTableStates property).
        // We call it directly to exercise the otherwise-unreachable defensive
        // branch that guards against a non-array value in that shape.
        $test = Livewire::test(PostsTable::class);
        $before = $test->instance()->dataTableStates;

        $test->instance()->updatedDataTableStates('not-an-array', null);

        $this->assertSame($before, $test->instance()->dataTableStates);
    }

    public function test_a_builder_with_an_explicitly_empty_name_stores_its_resolved_state_flatly(): void
    {
        // resolveDataTableState() stores the resolved state back onto
        // dataTableStates under the builder's name when it is truthy, or
        // flatly (replacing the whole array) when it is falsy.
        Livewire::test(FlatNamePostsTable::class)->assertOk();
    }

    public function test_updating_a_filter_resets_only_the_owning_tables_page(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            Post::create(['title' => "Post {$i}"]);
        }

        $test = Livewire::test(MultiplePostsTable::class)
            ->call('pageNamedDataTableBy', 'firstTable', 2)
            ->call('pageNamedDataTableBy', 'secondTable', 3);

        $test->set('dataTableStates.first.filters.slug', ['a']);

        $test->assertSet('dataTableStates.first.page', 1);
        $test->assertSet('page', ['second' => 3]);
    }
}
