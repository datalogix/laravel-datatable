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

uses(TestCase::class);

test('a default sort on a non sortable column throws', function () {
    $builder = DataTableBuilder::make(key: 'sort-invalid')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->sort('title');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The default sort column [title] is not registered as sortable on any column.');

    $builder->apply(DataTableState::fromArray([]));
});

test('a default sort on a sortable column is applied', function () {
    $builder = DataTableBuilder::make(key: 'sort-valid')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->sort('title');

    $query = $builder->apply(DataTableState::fromArray([]));

    $this->assertStringContainsString('order by "title" asc', strtolower($query->toSql()));
});

test('an invalid direction is refused', function () {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The sort direction [not-a-real-direction] for [title] must be [asc] or [desc].');

    DataTableBuilder::make(key: 'sort-invalid-direction')->sort('title', 'not-a-real-direction');
});

test('sorts returns the default sorts with the direction in lower case', function () {
    $builder = DataTableBuilder::make(key: 'sort-uppercase-direction')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->sort('title', 'DESC');

    expect($builder->getSorts())->toBe(['title' => 'desc']);
});

test('sorts on columns that cannot be sorted fall back to the default', function () {
    $builder = DataTableBuilder::make(key: 'sort-unsortable-state')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->column(TextColumn::make('slug'))
        ->sort('title', 'desc');

    expect($builder->allowedSorts(['slug' => 'asc', 'body' => 'desc']))->toBe([]);

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['slug' => 'asc']]));

    $this->assertStringContainsString('order by "title" desc', strtolower($query->toSql()));
});

test('state sorts override the builders default sort', function () {
    $builder = DataTableBuilder::make(key: 'sort-state-override')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->column(TextColumn::make('slug')->sortable())
        ->sort('title', 'asc');

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['slug' => 'desc']]));

    $sql = strtolower($query->toSql());

    $this->assertStringContainsString('order by "slug" desc', $sql);
    $this->assertStringNotContainsString('"title"', $sql);
});

test('state sorts for a column that is not sortable are ignored', function () {
    $builder = DataTableBuilder::make(key: 'sort-state-not-sortable')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->sortable());

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

    // Only the stable-sort tiebreaker is left.
    expect(strtolower($query->toSql()))->toEndWith('order by "posts"."id" asc');
});

test('the primary key breaks ties after the requested sorts', function () {
    $builder = DataTableBuilder::make(key: 'sort-stable')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable());

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'desc']]));

    expect(strtolower($query->toSql()))->toEndWith('order by "title" desc, "posts"."id" asc');
});

test('no tiebreaker is added when the table already sorts by the primary key', function () {
    $builder = DataTableBuilder::make(key: 'sort-stable-by-key')
        ->for(Post::class)
        ->column(TextColumn::make('id')->sortable());

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['id' => 'desc']]));

    expect(strtolower($query->toSql()))->toEndWith('order by "id" desc');
});

test('no tiebreaker is added when the base query already orders by the qualified key', function () {
    $builder = DataTableBuilder::make(key: 'sort-stable-base-key')
        ->for(Post::query()->orderByDesc('posts.id'))
        ->column(TextColumn::make('title'));

    $query = $builder->apply(DataTableState::fromArray([]));

    expect(strtolower($query->toSql()))->toEndWith('order by "posts"."id" desc');
});

test('the tiebreaker can be turned off', function () {
    $builder = DataTableBuilder::make(key: 'sort-stable-off')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->stableSort(false);

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

    expect(strtolower($query->toSql()))->toEndWith('order by "title" asc');
});

test('grouped distinct and union queries get no tiebreaker', function (\Closure $base) {
    $builder = DataTableBuilder::make(key: 'sort-stable-skipped')
        ->for($base())
        ->column(TextColumn::make('title'));

    $this->assertStringNotContainsString('order by', strtolower($builder->apply(DataTableState::fromArray([]))->toSql()));
})->with('queriesWithoutTiebreaker');

dataset('queriesWithoutTiebreaker', fn () => [
    'grouped' => [fn (): Builder => Post::query()->select('title')->groupBy('title')],
    'distinct' => [fn (): Builder => Post::query()->select('title')->distinct()],
    'union' => [fn (): Builder => Post::query()->select('title')->union(Post::query()->select('title'))],
]);

test('a sort replaces the order the query came with', function () {
    $builder = DataTableBuilder::make(key: 'sort-reorder')
        ->for(Post::query()->orderByDesc('created_at'))
        ->column(TextColumn::make('title')->sortable());

    $query = $builder->apply(DataTableState::fromArray(['sorts' => ['title' => 'asc']]));

    expect($query->toSql())->toEndWith('order by "title" asc, "posts"."id" asc');
});

test('a hand built state with a direction that is no string falls back to the default', function () {
    $builder = DataTableBuilder::make(key: 'sort-odd-direction')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->sort('title', 'desc');

    expect($builder->allowedSorts(['title' => ['x'], 'id' => 'up']))->toBe([]);
    $this->assertStringContainsString('order by "title" desc', strtolower($builder->apply(DataTableState::fromArray(['sorts' => ['title' => ['x']]]))->toSql()));
});

test('relation sort query refuses a to many path', function () {
    // The sortable columns and the allowed sorts refuse a to-many relation first: this is the guard of the query itself.
    $path = RelationPath::resolve(new PostWithRelations, 'tags.name');

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage("The data table can't sort by [tags.name]: [tags] doesn't hold a single record per row.");

    SortProbeBuilder::make(key: 'sort-probe')->probeRelationSortQuery(PostWithRelations::query(), $path, 'tags.name');
});

class SortProbeBuilder extends DataTableBuilder
{
    public function probeRelationSortQuery(Builder $query, RelationPath $path, string $sortColumn): Builder
    {
        return $this->relationSortQuery($query, $path, $sortColumn);
    }
}
