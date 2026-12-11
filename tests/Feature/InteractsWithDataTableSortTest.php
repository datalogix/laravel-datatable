<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefaultSort;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class);

test('sorting by a new column defaults to ascending and is namespaced by the derived table name', function () {
    Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title')
        ->assertSet('sort', ['posts' => 'title~asc']);
});

test('clicking the same column again toggles to descending', function () {
    $test = Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title');

    $test->call('sortDataTableBy', 'posts', 'title');

    $test->assertSet('sort', ['posts' => 'title~desc']);
});

test('clicking the same column a third time removes the sort entirely', function () {
    $test = Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title');

    $test->call('sortDataTableBy', 'posts', 'title');
    $test->call('sortDataTableBy', 'posts', 'title');

    $test->assertSet('sort', []);
});

test('clicking a different column sorts by it alone', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title');

    $test->call('sortDataTableBy', 'firstTable', 'slug');

    $test->assertSet('sort', ['first' => 'slug~asc']);
});

test('shift clicking a different column adds it after the previous one', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title');

    $test->call('sortDataTableBy', 'firstTable', 'slug', true);

    $test->assertSet('sort', ['first' => 'title~asc,slug~asc']);
});

test('shift clicking a sorted column flips it in its place and then takes it off', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title')
        ->call('sortDataTableBy', 'firstTable', 'slug', true);

    $test->call('sortDataTableBy', 'firstTable', 'title', true)
        ->assertSet('sort', ['first' => 'title~desc,slug~asc']);

    $test->call('sortDataTableBy', 'firstTable', 'title', true)
        ->assertSet('sort', ['first' => 'slug~asc']);
});

test('clicking a column of a multiple sort keeps only that column flipped', function () {
    Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title')
        ->call('sortDataTableBy', 'firstTable', 'slug', true)
        ->call('sortDataTableBy', 'firstTable', 'title')
        ->assertSet('sort', ['first' => 'title~desc']);
});

test('sorting one named table does not disturb the other', function () {
    $test = Livewire::test(MultiplePostsTable::class)
        ->call('sortDataTableBy', 'firstTable', 'title');

    $test->call('sortDataTableBy', 'secondTable', 'slug');

    $test->assertSet('sort', ['first' => 'title~asc', 'second' => 'slug~asc']);
});

test('a sort value provided through the url round trips for a named table', function () {
    $test = Livewire::withQueryParams(['sort' => ['first' => 'title~desc']])
        ->test(MultiplePostsTable::class);

    $test->assertSet('dataTableStates.first.sorts', ['title' => 'desc']);
});

test('a sort value using colon or dot separators is normalized on the next toggle', function () {
    $test = Livewire::withQueryParams(['sort' => ['first' => 'title:desc']])
        ->test(MultiplePostsTable::class);

    $test->call('sortDataTableBy', 'secondTable', 'title');

    $test->assertSet('sort', ['first' => 'title:desc', 'second' => 'title~asc']);
});

test('toggling a sort three times on a builder with an explicitly empty name ends up flat and null', function () {
    // Only an explicitly empty name (never an auto-derived one) reaches the
    // bare/flat write and clear branches of the sort syncing logic.
    $test = Livewire::test(FlatNamePostsTable::class)
        ->call('sortDataTableBy', 'flatTable', 'title');

    $test->assertSet('sort', 'title~asc');

    $test->call('sortDataTableBy', 'flatTable', 'title');
    $test->assertSet('sort', 'title~desc');

    $test->call('sortDataTableBy', 'flatTable', 'title');
    $test->assertSet('sort', null);
});

test('a flat sort string using dot separators and directionless or empty segments is parsed correctly', function () {
    $test = Livewire::test(FlatNamePostsTable::class)
        ->set('sort', 'title.desc,,slug,~asc');

    $test->call('sortDataTableBy', 'flatTable', 'slug', true);

    // "title.desc" -> title desc (dot separator); the empty segment is
    // skipped; "slug" (no separator) already defaulted to asc, so the
    // shift-click above flips it to desc in its place; "~asc" has an
    // empty column and is discarded entirely.
    $test->assertSet('sort', 'title~desc,slug~desc');
});

test('a dotted column without a direction is kept whole instead of split', function () {
    $test = Livewire::test(PostsTableSortableByDottedColumns::class)
        ->set('sort', 'author.name,users.email.desc,users.name:ASC,notes.title.descending');

    $test->call('sortDataTableBy', 'flatTable', 'title', true);

    // "author.name" used to become column "author" + direction "name". A dot or colon only splits
    // off a real direction; "descending" isn't one, so "notes.title.descending" is a column too.
    $test->assertSet('sort', 'author.name~asc,users.email~desc,users.name~asc,notes.title.descending~asc,title~asc');
});

test('sorting by an empty column name normalizes away to nothing', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->call('sortDataTableBy', 'flatTable', '')
        ->assertSet('sort', null);
});

test('a descending default sort column flips to ascending instead of coming straight back', function () {
    $test = Livewire::test(PostsTableWithDefaultSort::class);
    $directions = [];

    foreach (range(1, 4) as $click) {
        $test->call('sortDataTableBy', 'posts', 'title');
        $directions[] = $test->get('dataTableStates.posts.sorts');
    }

    expect($directions)->toBe([
        ['title' => 'asc'],
        ['title' => 'desc'],
        ['title' => 'asc'],
        ['title' => 'desc'],
    ]);
});

test('taking off a sort other than the default goes back to the default', function () {
    Livewire::test(PostsTableWithDefaultSort::class)
        ->call('sortDataTableBy', 'posts', 'slug')
        ->assertSet('dataTableStates.posts.sorts', ['slug' => 'asc'])
        ->call('sortDataTableBy', 'posts', 'slug')
        ->call('sortDataTableBy', 'posts', 'slug')
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a sort restored from the session is kept when another column is clicked', function () {
    session([$this->dataTableSessionKey(PostsTableWithDefaultSort::class) => ['sorts' => ['slug' => 'desc']]]);

    Livewire::test(PostsTableWithDefaultSort::class)
        ->assertSet('dataTableStates.posts.sorts', ['slug' => 'desc'])
        ->call('sortDataTableBy', 'posts', 'title', true)
        ->assertSet('dataTableStates.posts.sorts', ['slug' => 'desc', 'title' => 'asc']);
});

test('a sort query that is not a string is ignored', function () {
    Livewire::withQueryParams(['sort' => ['posts' => ['a']]])
        ->test(PostsTable::class)
        ->assertOk()
        ->assertSet('dataTableStates.posts.sorts', []);
});

test('a click leaves out a url sort on a column that is not sortable', function () {
    Livewire::withQueryParams(['sort' => ['posts' => 'slug~desc']])
        ->test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title', true)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'asc'])
        ->assertSet('sort', ['posts' => 'title~asc']);
});

test('a click on a column that is not sortable changes nothing', function () {
    Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title')
        ->call('sortDataTableBy', 'posts', 'slug')
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'asc'])
        ->assertSet('sort', ['posts' => 'title~asc']);
});

test('going back to a url without the sort puts the default back', function () {
    Livewire::test(PostsTable::class)
        ->call('sortDataTableBy', 'posts', 'title')
        // What Livewire does on Back: the URL-bound property gets the value the earlier URL had.
        ->set('sort')
        ->assertSet('dataTableStates.posts.sorts', [])
        ->set('sort', ['posts' => 'title~desc'])
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a url direction in capitals is taken', function () {
    Livewire::withQueryParams(['sort' => ['posts' => 'title~DESC']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a sort saved in another case is restored normalized', function () {
    session([$this->dataTableSessionKey(PostsTable::class) => ['sorts' => [' title ' => 'DESC']]]);

    Livewire::test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a url sort segment with spaces around an old separator is taken', function () {
    Livewire::withQueryParams(['sort' => ['posts' => 'title:desc ,slug~asc']])
        ->test(PostsTable::class)
        ->assertSet('dataTableStates.posts.sorts', ['title' => 'desc']);
});

test('a sort without a column never reaches the url', function () {
    Livewire::test(FlatNamePostsTable::class)
        ->set('dataTableStates.sorts', ['' => 'asc'])
        ->assertSet('sort', null);
});

/**
 * Sortable by dotted columns only to read them back from the URL: it never renders the table, so they are
 * never queried.
 */
class PostsTableSortableByDottedColumns extends Component
{
    use InteractsWithDataTable;

    public function flatTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: '')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->column(TextColumn::make('author')->sortable('author.name'))
            ->column(TextColumn::make('email')->sortable('users.email'))
            ->column(TextColumn::make('name')->sortable('users.name'))
            ->column(TextColumn::make('notes')->sortable('notes.title.descending'));
    }

    public function render()
    {
        return '<div></div>';
    }
}
