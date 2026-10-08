<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class FilterMultiSelectTest extends TestCase
{
    public function test_an_array_value_is_applied_as_a_where_in(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();
        $state = DataTableState::fromArray(['filters' => ['slug' => ['a', 'b']]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertStringContainsString('"slug" in (?, ?)', strtolower($query->toSql()));
        $this->assertSame(['a', 'b'], $query->getBindings());
    }

    public function test_an_empty_array_value_applies_no_filter(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();
        $state = DataTableState::fromArray(['filters' => ['slug' => []]]);

        $query = Post::query();
        $filter->apply($query, $state);

        $this->assertSame([], $query->getBindings());
    }

    public function test_a_value_the_select_never_offered_applies_no_filter(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();

        $query = Post::query();
        $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => 'z']]));

        $this->assertSame([], $query->getBindings());
    }

    public function test_only_offered_values_of_an_array_reach_the_where_in(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->multiple();

        $query = Post::query();
        $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['a', 'z', 'b']]]));

        $this->assertSame(['a', 'b'], $query->getBindings());
    }

    public function test_numeric_option_keys_match_the_strings_the_browser_sends(): void
    {
        $filter = SelectFilter::make('is_admin')->options([0 => 'No', 1 => 'Yes'])->multiple();

        $query = Post::query();
        $filter->apply($query, DataTableState::fromArray(['filters' => ['is_admin' => '1']]));

        $this->assertSame(['1'], $query->getBindings());
    }

    public function test_grouped_options_are_offered_values_too(): void
    {
        $filter = SelectFilter::make('slug')->options(['Drafts' => ['a' => 'A'], 'Published' => ['b' => 'B']])->multiple();

        $query = Post::query();
        $filter->apply($query, DataTableState::fromArray(['filters' => ['slug' => ['b', 'Drafts']]]));

        $this->assertSame(['b'], $query->getBindings());
    }

    public function test_a_non_scalar_value_applies_no_filter(): void
    {
        $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple();

        $query = Post::query();
        $filter->apply($query, new DataTableState(filters: ['slug' => new \stdClass]));

        $this->assertSame([], $query->getBindings());
    }

    public function test_a_query_callback_only_receives_offered_values(): void
    {
        $received = 'not called';
        $filter = SelectFilter::make('slug')->options(['a' => 'A'])->multiple()->query(function ($query, $value) use (&$received) {
            $received = $value;
        });

        $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['slug' => 'z']]));
        $this->assertSame('not called', $received);

        $filter->apply(Post::query(), DataTableState::fromArray(['filters' => ['slug' => 'a']]));
        $this->assertSame('a', $received);
    }
}
