<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;

uses(TestCase::class);

function builder(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'has-non-default-state')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable()->searchable()->filterable())
        ->perPage(15);
}

function builderWithDefaultSort(): DataTableBuilder
{
    return DataTableBuilder::make(key: 'has-non-default-state-default-sort')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->column(TextColumn::make('slug'))
        ->sort('title', 'asc');
}

test('the declared default state is not a non default state', function () {
    $builder = builder();

    $state = new DataTableState(perPage: $builder->getPerPage());

    expect($builder->hasNonDefaultState($state))->toBeFalse();
});

test('a page past the first one is a non default state', function () {
    $builder = builder();

    expect($builder->hasNonDefaultState(new DataTableState(perPage: $builder->getPerPage(), page: 2)))->toBeTrue();
});

test('a per page different from the builders default is a non default state', function () {
    $builder = builder();

    expect($builder->hasNonDefaultState(new DataTableState(perPage: 30)))->toBeTrue();
});

test('a search term is a non default state', function () {
    $builder = builder();

    expect($builder->hasNonDefaultState(new DataTableState(search: 'hello', perPage: $builder->getPerPage())))->toBeTrue();
});

test('any filter is a non default state', function () {
    $builder = builder();

    expect($builder->hasNonDefaultState(new DataTableState(perPage: $builder->getPerPage(), filters: ['title' => 'hello'])))->toBeTrue();
});

test('a sort different from the builders default is a non default state', function () {
    $builder = builder();

    expect($builder->hasNonDefaultState(new DataTableState(sorts: ['title' => 'desc'], perPage: $builder->getPerPage())))->toBeTrue();
});

test('the same sorts in a different order are a non default state', function () {
    $builder = DataTableBuilder::make(key: 'has-non-default-state-sorted')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->column(TextColumn::make('slug')->sortable())
        ->sort('title', 'asc')
        ->sort('slug', 'desc');

    // The order is the sort priority, so this lists rows differently from the default. Clicking the
    // slug header a few times gets here, and "Clear filters" has to be there to undo it.
    $state = new DataTableState(sorts: ['slug' => 'desc', 'title' => 'asc'], perPage: $builder->getPerPage());

    expect($builder->hasNonDefaultState($state))->toBeTrue();
});

test('the builders own default sort in its own order is not a non default state', function () {
    $builder = DataTableBuilder::make(key: 'has-non-default-state-sorted')
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable())
        ->column(TextColumn::make('slug')->sortable())
        ->sort('title', 'asc')
        ->sort('slug', 'desc');

    $state = new DataTableState(sorts: ['title' => 'asc', 'slug' => 'desc'], perPage: $builder->getPerPage());

    expect($builder->hasNonDefaultState($state))->toBeFalse();
});

test('a per page the table does not offer is not a non default state', function () {
    // The table falls back to its own per-page for one it doesn't offer, so nothing is left to clear.
    expect(builderWithDefaultSort()->hasNonDefaultState(new DataTableState(sorts: ['title' => 'asc'], perPage: 7)))->toBeFalse();
});

test('no sorts on a table with a default sort is not a non default state', function () {
    // Without sorts the table sorts by its default.
    expect(builderWithDefaultSort()->hasNonDefaultState(new DataTableState(perPage: 15)))->toBeFalse();
});

test('a sort the table would ignore is not a non default state', function (array $sorts) {
    expect(builderWithDefaultSort()->hasNonDefaultState(new DataTableState(sorts: $sorts, perPage: 15)))->toBeFalse();
})->with('ignoredSorts');

dataset('ignoredSorts', fn () => [
    'a column that is not sortable' => [['slug' => 'desc']],
    'a direction that is not asc or desc' => [['title' => 'sideways']],
]);

test('an emptied filter is not a non default state', function (array $filters) {
    $builder = builder()->filter(SelectFilter::make('slug')->options(['a' => 'A']));

    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: $filters)))->toBeFalse();
})->with('emptiedFilters');

dataset('emptiedFilters', fn () => [
    'an empty string' => [['title' => '']],
    'an empty array' => [['slug' => []]],
    'null' => [['title' => null]],
    'a filter the table does not have' => [['unknown' => 'value']],
]);

test('an emptied filter with a default value is a non default state', function () {
    $builder = builder()->filter(SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->defaultValue('a'));

    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15)))->toBeFalse();
    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => 'a'])))->toBeFalse();
    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => ''])))->toBeTrue();
    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['slug' => 'b'])))->toBeTrue();
});

test('an emptied relation filter arriving nested is not a non default state', function () {
    $builder = builder()->column(TextColumn::make('author.name')->filterable());

    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['author' => ['name' => '']])))->toBeFalse();
    expect($builder->hasNonDefaultState(new DataTableState(perPage: 15, filters: ['author' => ['name' => 'ada']])))->toBeTrue();
});
