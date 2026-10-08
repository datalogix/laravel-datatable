<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

class DataTableBuilderHasNonDefaultStateTest extends TestCase
{
    protected function builder(): DataTableBuilder
    {
        return DataTableBuilder::make(key: 'has-non-default-state')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable()->filterable())
            ->perPage(15);
    }

    public function test_the_declared_default_state_is_not_a_non_default_state(): void
    {
        $builder = $this->builder();

        $state = new DataTableState(perPage: $builder->getPerPage());

        $this->assertFalse($builder->hasNonDefaultState($state));
    }

    public function test_a_page_past_the_first_one_is_a_non_default_state(): void
    {
        $builder = $this->builder();

        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: $builder->getPerPage(), page: 2)));
    }

    public function test_a_per_page_different_from_the_builders_default_is_a_non_default_state(): void
    {
        $builder = $this->builder();

        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: 30)));
    }

    public function test_a_search_term_is_a_non_default_state(): void
    {
        $builder = $this->builder();

        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(search: 'hello', perPage: $builder->getPerPage())));
    }

    public function test_any_filter_is_a_non_default_state(): void
    {
        $builder = $this->builder();

        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: $builder->getPerPage(), filters: ['title' => 'hello'])));
    }

    public function test_a_sort_different_from_the_builders_default_is_a_non_default_state(): void
    {
        $builder = $this->builder();

        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: $builder->getPerPage(), sorts: ['title' => 'desc'])));
    }

    public function test_the_same_sorts_in_a_different_order_are_a_non_default_state(): void
    {
        $builder = DataTableBuilder::make(key: 'has-non-default-state-sorted')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('slug')->sortable())
            ->sort('title', 'asc')
            ->sort('slug', 'desc');

        // The order is the sort priority, so this lists rows differently from the default. Clicking the
        // slug header a few times gets here, and "Clear filters" has to be there to undo it.
        $state = new DataTableState(perPage: $builder->getPerPage(), sorts: ['slug' => 'desc', 'title' => 'asc']);

        $this->assertTrue($builder->hasNonDefaultState($state));
    }

    public function test_the_builders_own_default_sort_in_its_own_order_is_not_a_non_default_state(): void
    {
        $builder = DataTableBuilder::make(key: 'has-non-default-state-sorted')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('slug')->sortable())
            ->sort('title', 'asc')
            ->sort('slug', 'desc');

        $state = new DataTableState(perPage: $builder->getPerPage(), sorts: ['title' => 'asc', 'slug' => 'desc']);

        $this->assertFalse($builder->hasNonDefaultState($state));
    }

    public function test_an_emptied_filter_is_not_a_non_default_state(): void
    {
        $builder = $this->builder()->filter(SelectFilter::make('slug')->options(['a' => 'A']));

        foreach ([['title' => ''], ['slug' => []], ['title' => null], ['unknown' => 'value']] as $filters) {
            $this->assertFalse($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: $filters)), json_encode($filters));
        }
    }

    public function test_an_emptied_filter_with_a_default_value_is_a_non_default_state(): void
    {
        $builder = $this->builder()->filter(SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->defaultValue('a'));

        $this->assertFalse($builder->hasNonDefaultState(new DataTableState(perPage: 15)));
        $this->assertFalse($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => 'a'])));
        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => ''])));
        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => 'b'])));
    }

    public function test_an_emptied_relation_filter_arriving_nested_is_not_a_non_default_state(): void
    {
        $builder = $this->builder()->column(TextColumn::make('author.name')->filterable());

        $this->assertFalse($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['author' => ['name' => '']])));
        $this->assertTrue($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['author' => ['name' => 'ada']])));
    }
}
