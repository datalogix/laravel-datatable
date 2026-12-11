<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

beforeEach(function () {
    // Exports written in the request land on the export disk: kept off testbench's own storage.
    Storage::fake('local');
});

test('the bulk bar opens the export modal for the selection or everything selected', function () {
    $test = Livewire::test(ExportSelectedPostsTable::class);
    $html = html_entity_decode($test->html(), ENT_QUOTES);

    $this->assertStringContainsString('x-on:click="openExport(allMatching ? null : selectedIds)"', $html);
    $this->assertStringContainsString("this.\$wire.\$set('dataTableExportRecordKeys', recordKeys === null ? null : [...recordKeys], false)", DataTableScript::contents());

    // Only this table's call lights the button up: the key is the call's only argument.
    $this->assertStringContainsString("wire:target=\"openDataTableExport('posts')\"", $html);
});

test('preparing the export of a selection keeps its keys for the modal', function () {
    $first = Post::create(['title' => 'First']);
    $second = Post::create(['title' => 'Second']);

    Livewire::test(ExportSelectedPostsTable::class)
        ->call('prepareDataTableExport', 'posts', [$first->id, $second->id])
        ->assertSet('dataTableExportRecordKeys', [$first->id, $second->id])
        ->assertSee('Only the 2 selected rows are exported.')
        ->call('prepareDataTableExport', 'posts', null)
        ->assertSet('dataTableExportRecordKeys', null)
        ->assertDontSee('selected rows are exported');
});

test('the export modal sends the selection with the format columns and separator picked', function () {
    $html = html_entity_decode(Livewire::test(ExportSelectedPostsTable::class)->html(), ENT_QUOTES);

    // The format, rows, columns and separator go along as the modal's properties.
    $this->assertStringContainsString("wire.runDataTableExport('posts')", $html);
    $this->assertStringContainsString("wire:target=\"runDataTableExport('posts')\"", $html);
});

test('preparing the export of more rows than the selection limit is refused', function () {
    config(['datatable.max_selection' => 1]);

    Livewire::test(ExportSelectedPostsTable::class)
        ->call('prepareDataTableExport', 'posts', [1, 2])
        ->assertStatus(422);
});

test('closing a background export keeps the selection the form was opened for', function () {
    $post = Post::create(['title' => 'First']);

    Livewire::test(ExportSelectedPostsTable::class)
        ->call('prepareDataTableExport', 'posts', [$post->id])
        ->call('resetDataTableExport', 'posts')
        ->assertSet('dataTableExportRecordKeys', [$post->id]);
});

test('the bulk bar has no export when the table is not exportable or the user may not', function () {
    $this->assertStringNotContainsString('Export selected', Livewire::test(PostsActionsTable::class)->html());
    $this->assertStringNotContainsString('Export selected', Livewire::test(ExportSelectedUnauthorizedPostsTable::class)->html());
});

test('exporting the selection downloads only those rows', function () {
    $first = Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);
    $third = Post::create(['title' => 'Third']);

    $test = Livewire::test(ExportSelectedPostsTable::class)->call('exportDataTable', 'posts', 'csv', [$first->id, $third->id], null);

    $response = $this->followDownload($test)->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $content = $response->streamedContent();

    $this->assertStringContainsString('First', $content);
    $this->assertStringContainsString('Third', $content);
    $this->assertStringNotContainsString('Second', $content);
});

test('exporting everything selected goes to the background past the async threshold', function () {
    Bus::fake();
    Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);

    Livewire::test(ExportSelectedPostsTable::class)
        ->call('exportDataTable', 'posts', 'csv', null, null)
        ->assertNotSet('dataTableExportJobs.posts.id', null);
});

test('the modal button exports only the rows picked in the bulk bar', function () {
    $first = Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);

    $test = Livewire::test(ExportSelectedPostsTable::class)
        ->call('prepareDataTableExport', 'posts', [$first->id])
        ->call('runDataTableExport', 'posts');

    $content = $this->followDownload($test)->streamedContent();

    $this->assertStringContainsString('First', $content);
    $this->assertStringNotContainsString('Second', $content);
});

test('a selected key outside the tables query is not exported', function () {
    $mine = Post::create(['title' => 'Mine']);
    $theirs = Post::create(['title' => 'Theirs']);

    $test = Livewire::test(ScopedExportSelectedPostsTable::class)
        ->call('exportDataTable', 'posts', 'csv', [$mine->id, $theirs->id], ['title']);

    $content = $this->followDownload($test)->streamedContent();

    $this->assertStringContainsString('Mine', $content);
    $this->assertStringNotContainsString('Theirs', $content);
});

class ExportSelectedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::make('touch')->call('touchSelected'))
            ->exportable(fn ($config) => $config->async(2));
    }

    public function touchSelected(): void {}

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ExportSelectedUnauthorizedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->bulkAction(BulkAction::make('touch')->call('touchSelected'))
            ->exportable(fn ($config) => $config->authorize(fn () => false));
    }

    public function touchSelected(): void {}

    public function render()
    {
        return view('fixtures::posts-table');
    }
}

class ScopedExportSelectedPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::query()->where('title', 'Mine'))
            ->column(TextColumn::make('title'))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
