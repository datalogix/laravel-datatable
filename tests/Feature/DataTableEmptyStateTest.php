<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('a table without rows says so', function () {
    Livewire::test(EmptyStatePostsTable::class)
        ->assertSee('No records found.')
        ->assertDontSee('No records match the search or filters.');
});

test('a search that leaves no rows says so and offers to clear it', function () {
    Post::create(['title' => 'Hello']);

    $html = Livewire::test(EmptyStatePostsTable::class)
        ->set('dataTableStates.posts.search', 'nothing like it')
        ->assertSee('No records match the search or filters.')
        ->assertDontSee('No records found.')
        ->html();

    expect(html_entity_decode($html, ENT_QUOTES))->toContain('wire:click="resetDataTableState(\'posts\')"');
});

test('a filter that leaves no rows says so too', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    Livewire::test(EmptyStatePostsTable::class)
        ->set('dataTableStates.posts.filters.slug', 'other')
        ->assertSee('No records match the search or filters.');
});

test('the empty slots take the place of the messages', function () {
    Livewire::test(EmptyStatePostsTableWithSlots::class)
        ->assertSee('Write the first post')
        ->assertDontSee('No records found.')
        ->assertDontSee('Nothing like that here.')
        ->set('dataTableStates.posts.search', 'nothing like it')
        ->assertSee('Nothing like that here.')
        ->assertDontSee('Write the first post')
        ->assertDontSee('No records match the search or filters.');
});

test('the messages are set per table, with the config as default', function () {
    config(['datatable.empty_search_message' => 'Nothing matches.']);

    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class);

    expect($builder->getEmptySearchMessage())->toBe('Nothing matches.')
        ->and($builder->emptySearchMessage('No posts match.')->getEmptySearchMessage())->toBe('No posts match.');
});

test('a table is filtered by a search or a filter away from its default', function () {
    $builder = DataTableBuilder::make(name: 'posts')->for(Post::class)
        ->filter(SelectFilter::make('slug')->options(['a' => 'A', 'b' => 'B'])->defaultValue('a'));

    expect($builder->isFiltered(DataTableState::fromArray([])))->toBeFalse()
        ->and($builder->isFiltered(DataTableState::fromArray(['filters' => ['slug' => 'a']])))->toBeFalse()
        ->and($builder->isFiltered(DataTableState::fromArray(['filters' => ['slug' => 'b']])))->toBeTrue()
        ->and($builder->isFiltered(DataTableState::fromArray(['search' => 'x'])))->toBeTrue()
        ->and($builder->isFiltered(DataTableState::fromArray(['page' => 3, 'sorts' => ['title' => 'desc']])))->toBeFalse();
});

class EmptyStatePostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable())
            ->filter(SelectFilter::make('slug')->options(['hello' => 'Hello', 'other' => 'Other']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class EmptyStatePostsTableWithSlots extends EmptyStatePostsTable
{
    public function render()
    {
        return view('fixtures::posts-table-with-empty-slots');
    }
}
