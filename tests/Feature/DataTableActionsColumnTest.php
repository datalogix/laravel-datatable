<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithActionsColumn;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, ComparesTallKitColumnAttributes::class);

// Whitespace and the block markers Livewire puts around @if.
const MARKERS = '(?:\s*<!--\[if (?:BLOCK|ENDBLOCK)\]><!\[endif\]-->)*\s*';

test('the actions column is pinned to the right edge in the header the rows and the filter row', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $html = Livewire::test(PostsTableWithActionsColumn::class)
        ->assertSeeHtml('<tk:table.column label="Actions" class="w-0" sticky />')
        ->assertSeeHtml('<tk:table.cell align="right" sticky>')
        ->html();

    expect($html)->toMatch('/<tk:table\.cell sticky \/>'.MARKERS.'<\/tr>'.MARKERS.'<tk:table\.columns\.row>/');
    $this->assertStringNotContainsString('table-sticky-column', $html);
});

test('the summary row pins its actions cell with the tables own sticky cell', function () {
    $html = Livewire::test(SummarizedActionsPostsTable::class)->html();

    expect($html)->toMatch('/<tk:table\.cell sticky \/>'.MARKERS.'<\/tk:table\.row>'.MARKERS.'<\/tk:table\.footer>/');
    $this->assertStringNotContainsString('table-sticky-column', $html);
});

test('a table without actions renders no pinned column', function () {
    Livewire::test(PostsTable::class)
        ->assertDontSeeHtml('label="Actions"')
        ->assertDontSeeHtml('<tk:table.cell sticky');
});

test('the actions column takes no part in the order the visibility or the resizing', function () {
    $html = Livewire::test(PostsTableWithActionsColumn::class)->html();

    $this->assertStringNotContainsString($this->tallKitColumnAttributeName('column-key').'="actions"', $html);

    // A col of its own, with no key: it only keeps the width it had.
    $this->assertStringContainsString('<tk:table.col fixed="actions" />', $html);
    $this->assertStringContainsString('<tk:table.column label="Actions" class="w-0" sticky />', $html);
});

test('each action route is built once per row', function () {
    Post::create(['title' => 'A']);
    Post::create(['title' => 'B']);
    Post::create(['title' => 'C']);

    RoutedActionsPostsTable::$routes = 0;

    Livewire::test(RoutedActionsPostsTable::class);

    expect(RoutedActionsPostsTable::$routes)->toBe(3);
});

test('the row actions go into a menu from the dropdown threshold', function () {
    // Two actions on the first row reach the threshold of two; the second row has one left, shown as a button.
    Post::create(['title' => 'A']);
    Post::create(['title' => 'B']);

    $html = Livewire::test(DropdownActionsPostsTable::class)->html();

    expect(substr_count($html, '<tk:button.menu'))->toBe(1);
});

class RoutedActionsPostsTable extends Component
{
    use InteractsWithDataTable;

    public static int $routes = 0;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->action(Action::make('open')->route(function (Post $post) {
                static::$routes++;

                return "/posts/{$post->id}";
            }));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class SummarizedActionsPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->summarize('count'))
            ->action(Action::show()->url(fn (Post $post) => "/posts/{$post->id}"));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class DropdownActionsPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->action(Action::make('open')->url(fn (Post $post) => "/posts/{$post->id}"))
            ->action(Action::make('approve')->call('approve')->visible(fn (Post $post): bool => $post->title === 'A'))
            ->actionsAsDropdown(2);
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
