<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\RelationPath;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostWithRelations;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

class InteractsWithSortTest extends TestCase
{
    public function test_a_default_sort_on_a_non_sortable_column_throws(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-invalid')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->sort('title');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The default sort column [title] is not registered as sortable on any column.');

        $builder->apply(DataTableState::fromArray([]));
    }

    public function test_a_default_sort_on_a_sortable_column_is_applied(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-valid')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->sort('title');

        $query = $builder->apply(DataTableState::fromArray([]));

        $this->assertStringContainsString('order by "title" asc', strtolower($query->toSql()));
    }

    public function test_an_invalid_direction_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The sort direction [not-a-real-direction] for [title] must be [asc] or [desc].');

        DataTableBuilder::make(key: 'sort-invalid-direction')->sort('title', 'not-a-real-direction');
    }

    public function test_sorts_returns_the_default_sorts_with_the_direction_in_lower_case(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-uppercase-direction')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->sort('title', 'DESC');

        $this->assertSame(['title' => 'desc'], $builder->sorts());
    }

    public function test_sorts_on_columns_that_cannot_be_sorted_fall_back_to_the_default(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-unsortable-state')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('slug'))
            ->sort('title', 'desc');

        $this->assertSame([], $builder->allowedSorts(['slug' => 'asc', 'body' => 'desc']));

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['slug' => 'asc']]));

        $this->assertStringContainsString('order by "title" desc', strtolower($query->toSql()));
    }

    public function test_descending_direction_is_respected(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-desc')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->sort('title', 'desc');

        $query = $builder->apply(DataTableState::fromArray([]));

        $this->assertStringContainsString('order by "title" desc', strtolower($query->toSql()));
    }

    public function test_state_sorts_override_the_builders_default_sort(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-state-override')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('slug')->sortable())
            ->sort('title', 'asc');

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['slug' => 'desc']]));

        $sql = strtolower($query->toSql());

        $this->assertStringContainsString('order by "slug" desc', $sql);
        $this->assertStringNotContainsString('"title"', $sql);
    }

    public function test_state_sorts_for_a_column_that_is_not_sortable_are_ignored(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-state-not-sortable')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->sortable());

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

        // Only the stable-sort tiebreaker is left.
        $this->assertStringEndsWith('order by "posts"."id" asc', strtolower($query->toSql()));
    }

    public function test_the_primary_key_breaks_ties_after_the_requested_sorts(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-stable')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable());

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

        $this->assertStringEndsWith('order by "title" desc, "posts"."id" asc', strtolower($query->toSql()));
    }

    public function test_no_tiebreaker_is_added_when_the_table_already_sorts_by_the_primary_key(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-stable-by-key')
            ->for(Post::class)
            ->column(TextColumn::make('id')->sortable());

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['id' => 'desc']]));

        $this->assertStringEndsWith('order by "id" desc', strtolower($query->toSql()));
    }

    public function test_no_tiebreaker_is_added_when_the_base_query_already_orders_by_the_qualified_key(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-stable-base-key')
            ->for(Post::query()->orderByDesc('posts.id'))
            ->column(TextColumn::make('title'));

        $query = $builder->apply(DataTableState::fromArray([]));

        $this->assertStringEndsWith('order by "posts"."id" desc', strtolower($query->toSql()));
    }

    public function test_the_tiebreaker_can_be_turned_off(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-stable-off')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->stableSort(false);

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

        $this->assertStringEndsWith('order by "title" asc', strtolower($query->toSql()));
    }

    #[DataProvider('queriesWithoutTiebreaker')]
    public function test_grouped_distinct_and_union_queries_get_no_tiebreaker(\Closure $base): void
    {
        $builder = DataTableBuilder::make(key: 'sort-stable-skipped')
            ->for($base())
            ->column(TextColumn::make('title'));

        $this->assertStringNotContainsString('order by', strtolower($builder->apply(DataTableState::fromArray([]))->toSql()));
    }

    public static function queriesWithoutTiebreaker(): array
    {
        return [
            'grouped' => [fn (): Builder => Post::query()->select('title')->groupBy('title')],
            'distinct' => [fn (): Builder => Post::query()->select('title')->distinct()],
            'union' => [fn (): Builder => Post::query()->select('title')->union(Post::query()->select('title'))],
        ];
    }

    public function test_a_sort_replaces_the_order_the_query_came_with(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-reorder')
            ->for(Post::query()->orderByDesc('created_at'))
            ->column(TextColumn::make('title')->sortable());

        $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

        $this->assertStringEndsWith('order by "title" asc, "posts"."id" asc', $query->toSql());
    }

    public function test_a_hand_built_state_with_a_direction_that_is_no_string_falls_back_to_the_default(): void
    {
        $builder = DataTableBuilder::make(key: 'sort-odd-direction')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->sort('title', 'desc');

        $this->assertSame([], $builder->allowedSorts(['title' => ['x'], 'id' => 'up']));
        $this->assertStringContainsString('order by "title" desc', strtolower($builder->apply(DataTableState::fromArray(['sorts' => ['title' => ['x']]]))->toSql()));
    }

    public function test_relation_sort_query_refuses_a_to_many_path(): void
    {
        // The sortable columns and the allowed sorts refuse a to-many relation first: this is the guard of the query itself.
        $path = RelationPath::resolve(new PostWithRelations, 'tags.name');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The data table can't sort by [tags.name]: [tags] doesn't hold a single record per row.");

        SortProbeBuilder::make(key: 'sort-probe')->probeRelationSortQuery(PostWithRelations::query(), $path, 'tags.name');
    }
}

class SortProbeBuilder extends DataTableBuilder
{
    public function probeRelationSortQuery(Builder $query, RelationPath $path, string $sortColumn): Builder
    {
        return $this->relationSortQuery($query, $path, $sortColumn);
    }
}
