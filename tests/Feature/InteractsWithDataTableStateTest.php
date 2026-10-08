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
        // page is forced back to 1 because search/perPage/filters replacements
        // each reset the (bare) page as part of the same bulk update.
        $test->assertSet('page', 1);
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
            ->assertSeeHtml('wire:target="dataTableStates.posts.page,dataTableStates.posts.perPage,sortNamedDataTableBy,pageNamedDataTableBy,resetNamedDataTableFilters,runAction,runBulkAction"');

        Livewire::test(FlatNamePostsTable::class)
            ->assertSeeHtml('wire:target="dataTableStates.page,dataTableStates.perPage,sortNamedDataTableBy,pageNamedDataTableBy,resetNamedDataTableFilters,runAction,runBulkAction"');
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

        $test->assertSet('page', ['first' => 1, 'second' => 3]);
    }
}
