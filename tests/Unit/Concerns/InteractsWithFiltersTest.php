<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

class InteractsWithFiltersTest extends TestCase
{
    public function test_has_filters_and_has_filterable_columns_are_false_by_default(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-none')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $this->assertFalse($builder->hasFilters());
        $this->assertFalse($builder->hasFilterableColumns());
    }

    public function test_has_filters_is_true_when_a_standalone_filter_is_registered(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-standalone')
            ->for(Post::class)
            ->filter(InputFilter::make(name: 'title'));

        $this->assertTrue($builder->hasFilters());
        $this->assertFalse($builder->hasFilterableColumns());
    }

    public function test_has_filterable_columns_is_true_when_a_column_is_filterable(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-column')
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable());

        $this->assertTrue($builder->hasFilterableColumns());
        $this->assertFalse($builder->hasFilters());
    }

    public function test_apply_filters_applies_a_standalone_filter(): void
    {
        Post::create(['title' => 'Hello']);
        Post::create(['title' => 'World']);

        $builder = DataTableBuilder::make(key: 'filters-apply-standalone')
            ->for(Post::class)
            ->filter(InputFilter::make(name: 'title'));

        $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'Hello']]))->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Hello', $rows->first()->title);
    }

    public function test_apply_filters_applies_a_filterable_columns_filter(): void
    {
        Post::create(['title' => 'Hello']);
        Post::create(['title' => 'World']);

        $builder = DataTableBuilder::make(key: 'filters-apply-column')
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable());

        $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'World']]))->get();

        $this->assertCount(1, $rows);
        $this->assertSame('World', $rows->first()->title);
    }

    public function test_apply_filters_ignores_columns_that_are_not_marked_filterable(): void
    {
        Post::create(['title' => 'Hello']);
        Post::create(['title' => 'World']);

        $builder = DataTableBuilder::make(key: 'filters-apply-non-filterable')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'World']]))->get();

        $this->assertCount(2, $rows);
    }

    public function test_apply_filters_combines_standalone_filters_and_filterable_columns(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);
        Post::create(['title' => 'Hello', 'slug' => 'other']);
        Post::create(['title' => 'World', 'slug' => 'hello']);

        $builder = DataTableBuilder::make(key: 'filters-apply-combined')
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable())
            ->filter(InputFilter::make(name: 'slug'));

        $rows = $builder->apply(DataTableState::fromArray([
            'filters' => ['title' => 'Hello', 'slug' => 'hello'],
        ]))->get();

        $this->assertCount(1, $rows);
        $this->assertSame('hello', $rows->first()->slug);
    }

    public function test_column_filter_models_are_keyed_by_column_and_skip_columns_that_are_not_filterable(): void
    {
        $builder = DataTableBuilder::make('posts', key: 'filters-models')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->filterable());

        $this->assertSame(['slug' => 'dataTableStates.posts.filters.slug'], $builder->columnFilterModels());
    }

    public function test_column_filter_models_use_the_name_of_the_columns_filter_not_the_columns(): void
    {
        $builder = DataTableBuilder::make('posts', key: 'filters-models-custom')
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable('headline'));

        $this->assertSame(['title' => 'dataTableStates.posts.filters.headline'], $builder->columnFilterModels());
    }

    public function test_column_filter_models_use_the_flat_state_for_a_builder_with_an_empty_name(): void
    {
        $builder = DataTableBuilder::make('', key: 'filters-models-flat')
            ->for(Post::class)
            ->column(TextColumn::make('slug')->filterable());

        $this->assertSame(['slug' => 'dataTableStates.filters.slug'], $builder->columnFilterModels());
    }

    public function test_column_filter_models_are_empty_without_filterable_columns(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-models-none')
            ->for(Post::class)
            ->column(TextColumn::make('title'));

        $this->assertSame([], $builder->columnFilterModels());
    }

    public function test_the_filter_row_has_something_to_show_only_while_a_filter_sits_under_a_shown_column(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-visible')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->filterable()->hide());

        $this->assertFalse($builder->hasVisibleFilters());

        $builder->column(TextColumn::make('is_admin')->filterable());

        $this->assertTrue($builder->hasVisibleFilters());
    }

    public function test_two_filters_by_the_same_name_are_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table already has a filter named [status]. Give each filter its own name.');

        DataTableBuilder::make(key: 'filters-duplicate')->filter(InputFilter::make('status'))->filter(SelectFilter::make('status'));
    }

    public function test_a_filter_is_refused_when_a_filterable_column_already_has_its_name(): void
    {
        $builder = DataTableBuilder::make(key: 'filters-column-clash')
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table already has a filter named [title]. Give each filter its own name.');

        $builder->filter(InputFilter::make('title'));
    }
}
