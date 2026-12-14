<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('the filters sit in a panel behind a button that counts the active ones', function () {
    Livewire::test(CollapsibleFiltersPostsTable::class)
        ->assertSeeHtml('label="Filters"')
        ->assertSeeHtml('x-show="filtersOpen"')
        ->assertSeeHtml('wire:model.live.debounce.300ms="dataTableStates.posts.filters.slug"')
        ->filterDataTable('posts', 'slug', 'hello')
        ->assertSeeHtml('label="Filters (1)"')
        ->filterDataTable('posts', 'slug', '')
        ->assertSeeHtml('label="Filters"');
});

test('the filters stay next to the search by default', function () {
    $builder = DataTableBuilder::make(key: 'posts')->for(Post::class)->filter(InputFilter::make('slug'));

    expect($builder->hasCollapsibleFilters())->toBeFalse()
        ->and($builder->collapsibleFilters()->hasCollapsibleFilters())->toBeTrue()
        ->and($builder->collapsibleFilters(false)->hasCollapsibleFilters())->toBeFalse()
        ->and(DataTableBuilder::make(key: 'none')->collapsibleFilters()->hasCollapsibleFilters())->toBeFalse();
});

test('a filter counts as active when it narrows the table', function () {
    $builder = DataTableBuilder::make(key: 'posts')
        ->for(Post::class)
        ->filter(
            InputFilter::make('title')->defaultValue('Hello'),
            SelectFilter::make('slug')->options(['a' => 'A']),
            NumberRangeFilter::make('id'),
        );
    $count = fn (array $filters): int => $builder->countActiveFilters(DataTableState::fromArray(['filters' => $filters]));

    expect($count([]))->toBe(1)
        ->and($count(['title' => '']))->toBe(0)
        ->and($count(['slug' => 'not an option', 'id' => ['from' => '', 'to' => '']]))->toBe(1)
        ->and($count(['slug' => 'a', 'id' => ['from' => '1', 'to' => '']]))->toBe(3);
});

class CollapsibleFiltersPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->filter(InputFilter::make('slug'))
            ->collapsibleFilters();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
