<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class, RendersTallKitStubs::class);

test('a filter emptied against its default stays in the url', function () {
    Livewire::test(PostsTableWithDefaultFilter::class)
        ->set('dataTableStates.posts.filters.title', '')
        ->assertSet('filters', ['posts' => ['title' => '']]);
});

test('a multiple filter emptied against its default stays in the url as empty', function () {
    Livewire::test(PostsTableWithDefaultMultipleFilter::class)
        ->set('dataTableStates.posts.filters.title', [])
        ->assertSet('filters', ['posts' => ['title' => '']]);
});

test('a filter without a default leaves the url once emptied', function () {
    $test = Livewire::test(PostsTableWithDefaultFilter::class)
        ->set('dataTableStates.posts.filters.slug', 'a')
        ->set('dataTableStates.posts.filters.slug', '');

    expect($test->get('filters'))->toBeEmpty();
});

test('a filter emptied against its default survives a reload', function () {
    Livewire::withQueryParams(['filters' => ['posts' => ['title' => '']]])
        ->test(PostsTableWithDefaultFilter::class)
        ->assertSet('dataTableStates.posts.filters', ['title' => '']);
});

test('a link that brings any state of the table ignores what the session remembers', function () {
    session([$this->dataTableSessionKey(PostsTable::class) => ['search' => 'remembered', 'filters' => ['slug' => 'x']]]);

    Livewire::withQueryParams(['sort' => ['posts' => 'title~desc']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.search', '')
        ->assertSet('dataTableStates.posts.filters', [])
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a tampered search that is not a string is neither persisted nor fatal', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.search', ['x'])
        ->assertOk()
        ->assertSet('dataTableStates.posts.search', '');

    expect(session($this->dataTableSessionKey(PostsTable::class))['search'])->toBe('');

    Livewire::test(PostsTable::class)->assertOk();
});

test('a tampered search that is not a string clears the url of a table without a name', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.search', ['x'])
        ->assertOk()
        ->assertSet('search', null)
        ->assertSet('dataTableStates.search', '');
});

test('a tampered sort direction that is not a string is dropped', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.sorts', ['title' => ['x']])
        ->assertOk()
        ->assertSet('sort', null)
        ->assertSet('dataTableStates.posts.sorts', []);
});

test('tampered filters that are not an array are dropped from a table without a name', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.filters', 'abc')
        ->assertOk()
        ->assertSet('filters', null)
        ->assertSet('dataTableStates.filters', []);
});

test('tampered url properties that are arrays are cleared for a table without a name', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('page', ['x' => 2])
        ->call('pageDataTableTo', 'flatTable', 1)
        ->assertSet('page', null)
        ->set('perPage', ['x' => 5])
        ->set('dataTableStates.perPage', 0)
        ->assertSet('perPage', null)
        ->set('search', ['x' => 'a'])
        ->set('dataTableStates.search', '')
        ->assertSet('search', null);
});

/**
 * @return array<string, array{string, mixed, string, mixed}>
 */
dataset('urlPropertiesOfTheWrongShape', fn () => [
    'sort' => ['sort', 'junk', 'sorts', []],
    'page' => ['page', 5, 'page', 1],
    'per page' => ['perPage', 5, 'perPage', 0],
    'search' => ['search', 'junk', 'search', ''],
]);

test('a url value of the wrong shape for named tables is cleared with the table', function (string $property, mixed $value, string $field, mixed $cleared) {
    Livewire::test(MultiplePostsTable::class)
        ->set($property, $value)
        ->set("dataTableStates.first.{$field}", $cleared)
        ->assertSet($property, null);
})->with('urlPropertiesOfTheWrongShape');

test('a sort in the url of a table without a name is ignored by a named table', function () {
    Livewire::withQueryParams(['sort' => 'title~desc'])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', []);
});

test('a url sort on a column that is not sortable never reaches the state', function () {
    Livewire::withQueryParams(['sort' => ['posts' => 'slug~desc,title~asc']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'asc']);
});

/**
 * @return array<string, array{string, mixed, int}>
 */
dataset('tamperedPageAndPerPage', fn () => [
    'negative page' => ['page', -3, 1],
    'page with trailing text' => ['page', '3abc', 1],
    'page as an array' => ['page', ['x'], 1],
    'per page with trailing text' => ['perPage', '30abc', 15],
    'per page not offered' => ['perPage', 1000000, 15],
    'per page as an array' => ['perPage', ['x'], 15],
]);

test('a tampered page or page size resolves to a safe one in the state and the session', function (string $field, mixed $value, int $expected) {
    $this->createPosts(40);

    Livewire::test(PostsTable::class)
        ->set("dataTableStates.posts.{$field}", $value)
        ->assertOk()
        ->assertSet("dataTableStates.posts.{$field}", $expected);

    expect(session($this->dataTableSessionKey(PostsTable::class).".{$field}"))->toBe($expected);
})->with('tamperedPageAndPerPage');

test('a key the browser adds to a tables state never reaches the session', function () {
    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.injected', 'x');

    expect(array_keys(session($this->dataTableSessionKey(PostsTable::class))))->toBe(['sorts', 'page', 'perPage', 'search', 'filters']);
});

test('going back leaves a state the browser made up for no table alone', function () {
    Livewire::test(MultiplePostsTable::class)
        ->set('dataTableStates.ghost', ['x' => 1])
        ->set('search')
        ->assertSet('dataTableStates.ghost', ['x' => 1]);
});

test('url filters of a named table that are not an array are ignored', function () {
    Livewire::withQueryParams(['filters' => ['first' => 'abc']])
        ->test(MultiplePostsTable::class)
        ->assertOk()
        ->assertSet('dataTableStates.first.filters', []);
});

test('a url page below one is the first page', function () {
    $this->createPosts(12);

    Livewire::withQueryParams(['page' => ['first' => -2]])
        ->test(MultiplePostsTable::class)
        ->assertSet('dataTableStates.first.page', 1);

    Livewire::withQueryParams(['page' => -2])
        ->test(FlatNamePostsTable::class)
        ->assertSet('dataTableStates.page', 1);
});

test('a component cant mix a table without a name with named ones', function () {
    $component = new PostsTablesWithAndWithoutName;
    $component->resolveDataTableState($component->named());

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('A component can hold either one data table without a name or named ones, not both.');

    $component->resolveDataTableState($component->flat());
});

test('a component cant add a named table to one without a name', function () {
    $component = new PostsTablesWithAndWithoutName;
    $component->resolveDataTableState($component->flat());

    $this->expectException(LogicException::class);

    $component->resolveDataTableState($component->named());
});

test('a field the browser sets at the root of named tables is ignored', function () {
    Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title')
        ->set('dataTableStates.sorts', [])
        ->assertOk()
        ->assertSet('dataTableStates.first.sorts', ['title' => 'asc'])
        ->assertSet('sort', ['first' => 'title~asc']);
});

test('a whole state the browser sends without the named tables is ignored', function () {
    Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title')
        ->set('dataTableStates', ['sorts' => []])
        ->assertOk()
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'asc'])
        ->assertSet('sort', ['posts' => 'title~asc']);
});

test('a table name that is not a javascript identifier is watched by index', function () {
    $html = html_entity_decode(Livewire::test(PostsTableWithDashedName::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("\$watch(() => \$wire.dataTableStates['my-table'], () => resetSelection())", $html);
});

test('a page clamped to the last one does not count as a change to clear', function () {
    Post::create(['title' => 'Only one']);

    Livewire::test(PostsTable::class)
        ->set('dataTableStates.posts.page', 9)
        ->assertDontSeeHtml('tooltip="Clear filters"');
});

test('the table events only reach their own data table', function () {
    $html = Livewire::test(PostsTable::class)->html();

    $this->assertStringContainsString('x-on:table-ready.stop="ready = true"', $html);
    $this->assertStringContainsString('x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"', $html);
});

class PostsTableWithDefaultFilter extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->filter(SelectFilter::make('title')->options(['A' => 'A', 'B' => 'B'])->defaultValue('A'))
            ->filter(SelectFilter::make('slug')->options(['a' => 'A']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTableWithDefaultMultipleFilter extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->filter(SelectFilter::make('title')->options(['A' => 'A', 'B' => 'B'])->multiple()->defaultValue(['A']));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTableWithDashedName extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'my-table')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class PostsTablesWithAndWithoutName extends Component
{
    use InteractsWithDataTable;

    public function named(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class)->column(TextColumn::make('title'))->persistState(false);
    }

    public function flat(): DataTableBuilder
    {
        return DataTableBuilder::make(name: '')->for(Post::class)->column(TextColumn::make('title'))->persistState(false);
    }

    public function render()
    {
        return '<div></div>';
    }
}
