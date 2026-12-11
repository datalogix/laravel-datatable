<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('a hidden bulk action is not rendered and cannot be run', function () {
    $post = Post::create(['title' => 'First']);

    $test = Livewire::test(BulkOptionsPostsTable::class);
    $html = html_entity_decode($test->html(), ENT_QUOTES);

    $this->assertStringNotContainsString("'archive'", $html);
    $this->assertStringContainsString("'touch'", $html);

    $test->call('runDataTableBulkAction', 'posts', 'archive', [$post->id])->assertForbidden();

    Livewire::test(BulkOptionsPostsTable::class)
        ->call('resolveDataTableBulkConfirmMessage', 'posts', 'archive', [$post->id])
        ->assertForbidden();
});

test('a bulk action that keeps the selection does not reset it', function () {
    Post::create(['title' => 'First']);

    $html = html_entity_decode(Livewire::test(BulkOptionsPostsTable::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("runBulkAction('touch', { selectedIds, allMatching, confirm: null, danger: false, keepSelection: true })", $html);
    $this->assertStringContainsString("runBulkAction('delete', { selectedIds, allMatching, confirm: 'This action can\\u0027t be undone.', danger: true, keepSelection: false })", $html);
    $this->assertStringContainsString('.then(() => keepSelection || this.table?.resetSelection())', DataTableScript::contents());
    // Copies: Livewire empties the array it was given when the server forgets the selection, which would empty the
    // table's own selection on screen.
    $this->assertStringContainsString("this.\$wire.\$set('dataTableBulkRecordKeys', [...selectedIds], false)", DataTableScript::contents());
    $this->assertStringContainsString("this.\$wire.\$set('dataTableExportRecordKeys', recordKeys === null ? null : [...recordKeys], false)", DataTableScript::contents());
});

test('a selection limit below the matching rows is said in the bulk bar', function () {
    $this->createPosts(4);

    $html = Livewire::test(BulkOptionsPostsTable::class)->html();

    $this->assertStringContainsString("The 4 results can't all be selected at once: at most 3 can.", html_entity_decode($html, ENT_QUOTES));
});

test('select all is offered when the matching rows reach the selection limit exactly', function () {
    $this->createPosts(3);

    $html = html_entity_decode(Livewire::test(BulkOptionsPostsTable::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString('label="Select all 3 results"', $html);
    $this->assertStringNotContainsString("can't all be selected", $html);
});

test('a page holding every matching row says nothing about the selection limit', function () {
    $this->createPosts(2);

    $html = html_entity_decode(Livewire::test(BulkOptionsPostsTable::class)->html(), ENT_QUOTES);

    $this->assertStringNotContainsString("can't all be selected", $html);
    $this->assertStringNotContainsString('label="Select all', $html);
});

class BulkOptionsPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->perPage(2)
            ->perPageOptions([2])
            ->maxSelection(3)
            ->bulkAction(BulkAction::make('archive')->hidden()->handleUsing(fn () => 'archived'))
            ->bulkAction(BulkAction::make('touch')->keepSelection()->handleUsing(fn () => 'touched'))
            ->bulkAction(BulkAction::delete()->handleUsing(fn () => 'deleted'));
    }

    public function render()
    {
        return <<<'BLADE'
            <div><x-datatable :builder="$this->posts()" /></div>
        BLADE;
    }
}
