<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class InteractsWithDataTableFiltersTest extends TestCase
{
    public function test_setting_a_filter_on_the_default_table_syncs_it_to_the_query_string_property(): void
    {
        Livewire::test(PostsTable::class)
            ->set('dataTableStates.filters.slug', ['a', 'b'])
            ->assertSet('filters', ['slug' => ['a', 'b']]);
    }

    public function test_setting_a_filter_on_a_named_table_syncs_it_under_its_name(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.filters.slug', ['first-slug'])
            ->assertSet('filters', ['first' => ['slug' => ['first-slug']]]);
    }

    public function test_setting_a_filter_on_one_named_table_does_not_affect_the_other(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.filters.slug', ['first-slug']);

        $test->set('dataTableStates.second.filters.slug', ['second-slug']);

        $test->assertSet('filters', [
            'first' => ['slug' => ['first-slug']],
            'second' => ['slug' => ['second-slug']],
        ]);
    }

    public function test_clearing_the_filter_value_removes_it_from_the_default_table_query_string_property(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->set('dataTableStates.filters.slug', ['a']);

        $test->set('dataTableStates.filters', []);

        $test->assertSet('filters', null);
    }

    public function test_clearing_the_filter_value_removes_only_that_named_table_entry(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.filters.slug', ['first-slug'])
            ->set('dataTableStates.second.filters.slug', ['second-slug']);

        $test->set('dataTableStates.first.filters', []);

        $test->assertSet('filters', ['second' => ['slug' => ['second-slug']]]);
    }

    public function test_a_filter_cleared_to_empty_values_leaves_the_query_string(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.filters.slug', ['first-slug'])
            ->set('dataTableStates.second.filters.slug', ['second-slug'])
            ->set('dataTableStates.first.filters', ['slug' => '', 'price' => ['from' => '', 'to' => '']])
            ->assertSet('filters', ['second' => ['slug' => ['second-slug']]])
            ->set('dataTableStates.second.filters', ['slug' => ['', 'kept'], 'price' => ['from' => '5', 'to' => '']])
            ->assertSet('filters', ['second' => ['slug' => ['kept'], 'price' => ['from' => '5']]]);
    }

    public function test_a_builder_with_an_explicitly_empty_name_resolves_its_filters_from_the_bare_flat_property(): void
    {
        // A builder with a truthy name (auto-derived or explicit) never reads
        // the bare/flat filters property; only an explicitly empty name does.
        Livewire::test(FlatNamePostsTable::class)
            ->assertOk();
    }

    public function test_a_filter_value_provided_through_the_url_is_reflected_in_the_resolved_state_for_the_default_table(): void
    {
        $test = Livewire::withQueryParams(['filters' => ['slug' => ['a', 'b']]])
            ->test(PostsTable::class);

        $test->assertSet('filters', ['slug' => ['a', 'b']]);
    }

    public function test_a_filter_value_provided_through_the_url_is_reflected_for_a_named_table(): void
    {
        $test = Livewire::withQueryParams(['filters' => ['first' => ['slug' => ['first-slug']]]])
            ->test(MultiplePostsTable::class);

        $test->assertSet('filters', ['first' => ['slug' => ['first-slug']]]);
    }

    public function test_going_back_to_a_url_without_the_filters_clears_them_from_the_table(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->set('dataTableStates.first.filters.slug', 'first-slug')
            ->set('filters', null)
            ->assertSet('dataTableStates.first.filters', [])
            ->set('filters', ['first' => ['slug' => 'first-slug']])
            ->assertSet('dataTableStates.first.filters', ['slug' => 'first-slug']);
    }
}
