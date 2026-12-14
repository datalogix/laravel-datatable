<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('the pagination is tallkit\'s, paging through the table\'s own state', function () {
    $html = paginationViewHtml(PaginatedPostsTable::class);

    $this->assertStringContainsString('<tk:pagination ', $html);
    $this->assertStringContainsString("action=\"pageDataTableTo('posts', :page)\"", $html);
    $this->assertStringContainsString('per-page-name="dataTableStates.posts.perPage"', $html);
    $this->assertStringContainsString('jump="jump"', $html);
    $this->assertStringContainsString('total="count"', $html);
});

test('the search input stops at the length the search keeps', function () {
    Livewire::test(PaginatedPostsTable::class)->assertSeeHtml('aria-label="Search" maxlength="255"');

    config(['datatable.max_search_length' => null]);

    Livewire::test(PaginatedPostsTable::class)
        ->assertSeeHtml('aria-label="Search"')
        ->assertDontSeeHtml('maxlength=');
});

test('the search and the summaries are translated', function () {
    app()->setLocale('pt_BR');
    Post::create(['title' => 'a']);

    $html = paginationViewHtml(SummarizedPaginatedPostsTable::class);

    $this->assertStringContainsString('Soma:', $html);
    $this->assertStringContainsString('aria-label="Buscar"', paginationViewHtml(PaginatedPostsTable::class));
});

test('a table without a name binds its footer and search at the root of the state', function () {
    $html = paginationViewHtml(FlatNamePostsTable::class);

    $this->assertStringContainsString("action=\"pageDataTableTo('flatTable', :page)\"", $html);
    $this->assertStringContainsString('per-page-name="dataTableStates.perPage"', $html);
    $this->assertStringContainsString('wire:model.live.debounce.300ms="dataTableStates.search"', $html);
});

test('a table without pagination has no footer', function () {
    Post::create(['title' => 'a']);

    $this->assertStringNotContainsString('<tk:pagination', paginationViewHtml(UnpaginatedPostsTable::class));
});

test('a simple pagination shows the page and the page size, without a total or a way to select every row', function () {
    $this->createPosts(3);

    $html = paginationViewHtml(SimplePaginatedPostsTable::class);

    $this->assertStringContainsString('<tk:text label="Page 1"', $html);
    $this->assertMatchesRegularExpression('/<tk:pagination\.per-page .*name="dataTableStates\.posts\.perPage"/s', $html);
    $this->assertStringNotContainsString('total="count"', $html);
    $this->assertStringNotContainsString('Select all', $html);
});

test('a simple pagination goes to the next page and counts its rows for a test that asks', function () {
    $this->createPosts(3);

    Livewire::test(SimplePaginatedPostsTable::class)
        ->pageDataTable('posts', 2)
        ->assertDataTableSees('posts', 3)
        ->assertDataTableDoesntSee('posts', 1)
        ->assertDataTableCount('posts', 3)
        ->pageDataTable('posts', 9)
        ->assertSet('dataTableStates.posts.page', 2);
});

test('a simple pagination has no footer on an empty table', function () {
    $this->assertStringNotContainsString('<tk:pagination', paginationViewHtml(SimplePaginatedPostsTable::class));
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped.
 */
function paginationViewHtml(string $component): string
{
    return paginationViewDecode(Livewire::test($component)->html());
}

function paginationViewDecode(string $html): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode($html, ENT_QUOTES));
}

class PaginatedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class SummarizedPaginatedPostsTable extends PaginatedPostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(NumberColumn::make('id')->summarize('sum'));
    }
}

class UnpaginatedPostsTable extends PaginatedPostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()->for(Post::class)->column(TextColumn::make('title'))->paginated(false);
    }
}

class SimplePaginatedPostsTable extends PaginatedPostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::make('touch')->handleUsing(fn () => null))
            ->perPage(2)
            ->simplePagination();
    }
}
