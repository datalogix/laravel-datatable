<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefaultSort;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

class InteractsWithDataTableSortTest extends TestCase
{
    public function test_sorting_by_a_new_column_defaults_to_ascending_and_is_namespaced_by_the_derived_table_name(): void
    {
        Livewire::test(PostsTable::class)
            ->call('sortNamedDataTableBy', 'posts', 'title')
            ->assertSet('sort', ['posts' => 'title~asc']);
    }

    public function test_clicking_the_same_column_again_toggles_to_descending(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->call('sortNamedDataTableBy', 'posts', 'title');

        $test->call('sortNamedDataTableBy', 'posts', 'title');

        $test->assertSet('sort', ['posts' => 'title~desc']);
    }

    public function test_clicking_the_same_column_a_third_time_removes_the_sort_entirely(): void
    {
        $test = Livewire::test(PostsTable::class)
            ->call('sortNamedDataTableBy', 'posts', 'title');

        $test->call('sortNamedDataTableBy', 'posts', 'title');
        $test->call('sortNamedDataTableBy', 'posts', 'title');

        $test->assertSet('sort', []);
    }

    public function test_clicking_a_different_column_sorts_by_it_alone(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->call('sortNamedDataTableBy', 'firstTable', 'title');

        $test->call('sortNamedDataTableBy', 'firstTable', 'slug');

        $test->assertSet('sort', ['first' => 'slug~asc']);
    }

    public function test_shift_clicking_a_different_column_adds_it_after_the_previous_one(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->call('sortNamedDataTableBy', 'firstTable', 'title');

        $test->call('sortNamedDataTableBy', 'firstTable', 'slug', true);

        $test->assertSet('sort', ['first' => 'title~asc,slug~asc']);
    }

    public function test_shift_clicking_a_sorted_column_flips_it_in_its_place_and_then_takes_it_off(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->call('sortNamedDataTableBy', 'firstTable', 'title')
            ->call('sortNamedDataTableBy', 'firstTable', 'slug', true);

        $test->call('sortNamedDataTableBy', 'firstTable', 'title', true)
            ->assertSet('sort', ['first' => 'title~desc,slug~asc']);

        $test->call('sortNamedDataTableBy', 'firstTable', 'title', true)
            ->assertSet('sort', ['first' => 'slug~asc']);
    }

    public function test_clicking_a_column_of_a_multiple_sort_keeps_only_that_column_flipped(): void
    {
        Livewire::test(MultiplePostsTable::class)
            ->call('sortNamedDataTableBy', 'firstTable', 'title')
            ->call('sortNamedDataTableBy', 'firstTable', 'slug', true)
            ->call('sortNamedDataTableBy', 'firstTable', 'title')
            ->assertSet('sort', ['first' => 'title~desc']);
    }

    public function test_sorting_one_named_table_does_not_disturb_the_other(): void
    {
        $test = Livewire::test(MultiplePostsTable::class)
            ->call('sortNamedDataTableBy', 'firstTable', 'title');

        $test->call('sortNamedDataTableBy', 'secondTable', 'slug');

        $test->assertSet('sort', ['first' => 'title~asc', 'second' => 'slug~asc']);
    }

    public function test_a_sort_value_provided_through_the_url_round_trips_for_a_named_table(): void
    {
        $test = Livewire::withQueryParams(['sort' => ['first' => 'title~desc']])
            ->test(MultiplePostsTable::class);

        $test->assertSet('sort', ['first' => 'title~desc']);
    }

    public function test_a_sort_value_using_colon_or_dot_separators_is_normalized_on_the_next_toggle(): void
    {
        $test = Livewire::withQueryParams(['sort' => ['first' => 'title:desc']])
            ->test(MultiplePostsTable::class);

        $test->call('sortNamedDataTableBy', 'secondTable', 'title');

        $test->assertSet('sort', ['first' => 'title:desc', 'second' => 'title~asc']);
    }

    public function test_toggling_a_sort_three_times_on_a_builder_with_an_explicitly_empty_name_ends_up_flat_and_null(): void
    {
        // Only an explicitly empty name (never an auto-derived one) reaches the
        // bare/flat write and clear branches of the sort syncing logic.
        $test = Livewire::test(FlatNamePostsTable::class)
            ->call('sortNamedDataTableBy', 'flatTable', 'title');

        $test->assertSet('sort', 'title~asc');

        $test->call('sortNamedDataTableBy', 'flatTable', 'title');
        $test->assertSet('sort', 'title~desc');

        $test->call('sortNamedDataTableBy', 'flatTable', 'title');
        $test->assertSet('sort', null);
    }

    public function test_a_flat_sort_string_using_dot_separators_and_directionless_or_empty_segments_is_parsed_correctly(): void
    {
        $test = Livewire::test(FlatNamePostsTable::class)
            ->set('sort', 'title.desc,,slug,~asc');

        $test->call('sortNamedDataTableBy', 'flatTable', 'slug', true);

        // "title.desc" -> title desc (dot separator); the empty segment is
        // skipped; "slug" (no separator) already defaulted to asc, so the
        // shift-click above flips it to desc in its place; "~asc" has an
        // empty column and is discarded entirely.
        $test->assertSet('sort', 'title~desc,slug~desc');
    }

    public function test_a_dotted_column_without_a_direction_is_kept_whole_instead_of_split(): void
    {
        $test = Livewire::test(FlatNamePostsTable::class)
            ->set('sort', 'author.name,users.email.desc,users.name:ASC,notes.title.descending');

        $test->call('sortNamedDataTableBy', 'flatTable', 'title', true);

        // "author.name" used to become column "author" + direction "name". A dot or colon only splits
        // off a real direction; "descending" isn't one, so "notes.title.descending" is a column too.
        $test->assertSet('sort', 'author.name~asc,users.email~desc,users.name~asc,notes.title.descending~asc,title~asc');
    }

    public function test_sorting_by_an_empty_column_name_normalizes_away_to_nothing(): void
    {
        Livewire::test(FlatNamePostsTable::class)
            ->call('sortNamedDataTableBy', 'flatTable', '')
            ->assertSet('sort', null);
    }

    public function test_a_descending_default_sort_column_flips_to_ascending_instead_of_coming_straight_back(): void
    {
        $test = Livewire::test(PostsTableWithDefaultSort::class);
        $directions = [];

        foreach (range(1, 4) as $click) {
            $test->call('sortNamedDataTableBy', 'posts', 'title');
            $directions[] = $test->get('dataTableStates.posts.sorts');
        }

        $this->assertSame([
            ['title' => 'asc'],
            ['title' => 'desc'],
            ['title' => 'asc'],
            ['title' => 'desc'],
        ], $directions);
    }

    public function test_taking_off_a_sort_other_than_the_default_goes_back_to_the_default(): void
    {
        Livewire::test(PostsTableWithDefaultSort::class)
            ->call('sortNamedDataTableBy', 'posts', 'slug')
            ->assertSet('dataTableStates.posts.sorts', ['slug' => 'asc'])
            ->call('sortNamedDataTableBy', 'posts', 'slug')
            ->call('sortNamedDataTableBy', 'posts', 'slug')
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
    }

    public function test_a_sort_restored_from_the_session_is_kept_when_another_column_is_clicked(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithDefaultSort::class) => ['sorts' => ['slug' => 'desc']]]);

        Livewire::test(PostsTableWithDefaultSort::class)
            ->assertSet('dataTableStates.posts.sorts', ['slug' => 'desc'])
            ->call('sortNamedDataTableBy', 'posts', 'title', true)
            ->assertSet('dataTableStates.posts.sorts', ['slug' => 'desc', 'title' => 'asc']);
    }

    public function test_a_sort_query_that_is_not_a_string_is_ignored(): void
    {
        Livewire::withQueryParams(['sort' => ['posts' => ['a']]])
            ->test(PostsTable::class)
            ->assertOk()
            ->assertSet('dataTableStates.posts.sorts', []);
    }

    public function test_a_click_on_a_column_that_is_not_sortable_changes_nothing(): void
    {
        Livewire::test(PostsTable::class)
            ->call('sortNamedDataTableBy', 'posts', 'title')
            ->call('sortNamedDataTableBy', 'posts', 'slug')
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'asc'])
            ->assertSet('sort', ['posts' => 'title~asc']);
    }

    public function test_going_back_to_a_url_without_the_sort_puts_the_default_back(): void
    {
        Livewire::test(PostsTable::class)
            ->call('sortNamedDataTableBy', 'posts', 'title')
            // What Livewire does on Back: the URL-bound property gets the value the earlier URL had.
            ->set('sort', null)
            ->assertSet('dataTableStates.posts.sorts', [])
            ->set('sort', ['posts' => 'title~desc'])
            ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
    }
}
