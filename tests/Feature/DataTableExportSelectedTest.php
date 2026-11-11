<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsActionsTable;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Facades\Bus;
use Livewire\Component;
use Livewire\Livewire;

class DataTableExportSelectedTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_the_bulk_bar_opens_the_export_modal_for_the_selection_or_everything_selected(): void
    {
        $test = Livewire::test(ExportSelectedPostsTable::class);
        $html = html_entity_decode($test->html(), ENT_QUOTES);
        $modal = $test->instance()->dataTableModalName('export', $test->instance()->posts());

        $this->assertStringContainsString("\$wire.\$set('dataTableExportRecordKeys', allMatching ? null : selectedIds, false); \$wire.\$set('dataTableExportColumnOrder', exportLayout ?? [], false); \$wire.openDataTableExport('posts').then(() => \$dispatch('tallkit:modal-show', { name: '{$modal}' }))", $html);
        // Only this table's call lights the button up: the key is the call's only argument.
        $this->assertStringContainsString("wire:target=\"openDataTableExport('posts')\"", $html);
    }

    public function test_preparing_the_export_of_a_selection_keeps_its_keys_for_the_modal(): void
    {
        $first = Post::create(['title' => 'First']);
        $second = Post::create(['title' => 'Second']);

        Livewire::test(ExportSelectedPostsTable::class)
            ->call('prepareDataTableExport', 'posts', [$first->id, $second->id])
            ->assertSet('dataTableExportRecordKeys', [$first->id, $second->id])
            ->assertSee('Only the 2 selected rows are exported.')
            ->call('prepareDataTableExport', 'posts', null)
            ->assertSet('dataTableExportRecordKeys', null)
            ->assertDontSee('selected rows are exported');
    }

    public function test_the_export_modal_sends_the_selection_with_the_format_columns_and_separator_picked(): void
    {
        $html = html_entity_decode(Livewire::test(ExportSelectedPostsTable::class)->html(), ENT_QUOTES);

        // The format, rows, columns and separator go along as the modal's properties.
        $this->assertStringContainsString("\$wire.runDataTableExport('posts')", $html);
        $this->assertStringContainsString("wire:target=\"runDataTableExport('posts')\"", $html);
    }

    public function test_preparing_the_export_of_more_rows_than_the_selection_limit_is_refused(): void
    {
        config(['datatable.max_selection' => 1]);

        Livewire::test(ExportSelectedPostsTable::class)
            ->call('prepareDataTableExport', 'posts', [1, 2])
            ->assertStatus(422);
    }

    public function test_closing_a_background_export_keeps_the_selection_the_form_was_opened_for(): void
    {
        $post = Post::create(['title' => 'First']);

        Livewire::test(ExportSelectedPostsTable::class)
            ->call('prepareDataTableExport', 'posts', [$post->id])
            ->call('resetDataTableExport', 'posts')
            ->assertSet('dataTableExportRecordKeys', [$post->id]);
    }

    public function test_the_bulk_bar_has_no_export_when_the_table_is_not_exportable_or_the_user_may_not(): void
    {
        $this->assertStringNotContainsString('Export selected', Livewire::test(PostsActionsTable::class)->html());
        $this->assertStringNotContainsString('Export selected', Livewire::test(ExportSelectedUnauthorizedPostsTable::class)->html());
    }

    public function test_exporting_the_selection_downloads_only_those_rows(): void
    {
        $first = Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);
        $third = Post::create(['title' => 'Third']);

        $test = Livewire::test(ExportSelectedPostsTable::class)->call('exportDataTable', 'posts', 'csv', [$first->id, $third->id], null);

        $response = $this->followDownload($test)->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();

        $this->assertStringContainsString('First', $content);
        $this->assertStringContainsString('Third', $content);
        $this->assertStringNotContainsString('Second', $content);
    }

    public function test_exporting_everything_selected_goes_to_the_background_past_the_async_threshold(): void
    {
        Bus::fake();
        Post::create(['title' => 'First']);
        Post::create(['title' => 'Second']);

        Livewire::test(ExportSelectedPostsTable::class)
            ->call('exportDataTable', 'posts', 'csv', null, null)
            ->assertNotSet('dataTableExportJobs.posts.id', null);
    }
}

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
