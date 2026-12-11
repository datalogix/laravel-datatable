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

uses(TestCase::class);

test('has filters and has filterable columns are false by default', function () {
    $builder = DataTableBuilder::make(key: 'filters-none')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    expect($builder->hasFilters())->toBeFalse();
    expect($builder->hasFilterableColumns())->toBeFalse();
});

test('has filters is true when a standalone filter is registered', function () {
    $builder = DataTableBuilder::make(key: 'filters-standalone')
        ->for(Post::class)
        ->filter(InputFilter::make(name: 'title'));

    expect($builder->hasFilters())->toBeTrue();
    expect($builder->hasFilterableColumns())->toBeFalse();
});

test('has filterable columns is true when a column is filterable', function () {
    $builder = DataTableBuilder::make(key: 'filters-column')
        ->for(Post::class)
        ->column(TextColumn::make('title')->filterable());

    expect($builder->hasFilterableColumns())->toBeTrue();
    expect($builder->hasFilters())->toBeFalse();
});

test('apply filters applies a standalone filter', function () {
    Post::create(['title' => 'Hello']);
    Post::create(['title' => 'World']);

    $builder = DataTableBuilder::make(key: 'filters-apply-standalone')
        ->for(Post::class)
        ->filter(InputFilter::make(name: 'title'));

    $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'Hello']]))->get();

    expect($rows)->toHaveCount(1);
    expect($rows->first()->title)->toBe('Hello');
});

test('apply filters applies a filterable columns filter', function () {
    Post::create(['title' => 'Hello']);
    Post::create(['title' => 'World']);

    $builder = DataTableBuilder::make(key: 'filters-apply-column')
        ->for(Post::class)
        ->column(TextColumn::make('title')->filterable());

    $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'World']]))->get();

    expect($rows)->toHaveCount(1);
    expect($rows->first()->title)->toBe('World');
});

test('apply filters ignores columns that are not marked filterable', function () {
    Post::create(['title' => 'Hello']);
    Post::create(['title' => 'World']);

    $builder = DataTableBuilder::make(key: 'filters-apply-non-filterable')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    $rows = $builder->apply(DataTableState::fromArray(['filters' => ['title' => 'World']]))->get();

    expect($rows)->toHaveCount(2);
});

test('apply filters combines standalone filters and filterable columns', function () {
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

    expect($rows)->toHaveCount(1);
    expect($rows->first()->slug)->toBe('hello');
});

test('column filter models are keyed by column and skip columns that are not filterable', function () {
    $builder = DataTableBuilder::make('posts', key: 'filters-models')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->filterable());

    expect($builder->columnFilterModels())->toBe(['slug' => 'dataTableStates.posts.filters.slug']);
});

test('column filter models use the name of the columns filter not the columns', function () {
    $builder = DataTableBuilder::make('posts', key: 'filters-models-custom')
        ->for(Post::class)
        ->column(TextColumn::make('title')->filterable('headline'));

    expect($builder->columnFilterModels())->toBe(['title' => 'dataTableStates.posts.filters.headline']);
});

test('column filter models use the flat state for a builder with an empty name', function () {
    $builder = DataTableBuilder::make('', key: 'filters-models-flat')
        ->for(Post::class)
        ->column(TextColumn::make('slug')->filterable());

    expect($builder->columnFilterModels())->toBe(['slug' => 'dataTableStates.filters.slug']);
});

test('column filter models are empty without filterable columns', function () {
    $builder = DataTableBuilder::make(key: 'filters-models-none')
        ->for(Post::class)
        ->column(TextColumn::make('title'));

    expect($builder->columnFilterModels())->toBe([]);
});

test('the filter row has something to show only while a filter sits under a shown column', function () {
    $builder = DataTableBuilder::make(key: 'filters-visible')
        ->for(Post::class)
        ->column(TextColumn::make('title'))
        ->column(TextColumn::make('slug')->filterable()->hidden());

    expect($builder->hasVisibleFilters())->toBeFalse();

    $builder->column(TextColumn::make('is_admin')->filterable());

    expect($builder->hasVisibleFilters())->toBeTrue();
});

test('two filters by the same name are refused', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has a filter named [status]. Give each filter its own name.');

    DataTableBuilder::make(key: 'filters-duplicate')->filter(InputFilter::make('status'))->filter(SelectFilter::make('status'));
});

test('a filter is refused when a filterable column already has its name', function () {
    $builder = DataTableBuilder::make(key: 'filters-column-clash')
        ->for(Post::class)
        ->column(TextColumn::make('title')->filterable());

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('The data table already has a filter named [title]. Give each filter its own name.');

    $builder->filter(InputFilter::make('title'));
});

test('filter adds several filters in order', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->filter(InputFilter::make('title'), SelectFilter::make('slug'));

    expect(array_map(fn ($filter) => $filter->getName(), $builder->getFilters()))->toBe(['title', 'slug']);
});
