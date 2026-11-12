<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Component;
use Livewire\Livewire;

/**
 * A hidden bulk action is neither shown nor runnable; keepSelection() leaves the rows selected; a selection
 * limit too small for "select all" is said in the bulk bar.
 */
class DataTableBulkActionOptionsTest extends TestCase
{
    use RendersTallKitStubs;

    public function test_a_hidden_bulk_action_is_not_rendered_and_cannot_be_run(): void
    {
        $post = Post::create(['title' => 'First']);

        $test = Livewire::test(BulkOptionsPostsTable::class);
        $html = html_entity_decode($test->html(), ENT_QUOTES);

        $this->assertStringNotContainsString("'archive'", $html);
        $this->assertStringContainsString("'touch'", $html);

        $test->call('runDataTableBulkAction', 'posts', 'archive', [$post->id])->assertForbidden();

        Livewire::test(BulkOptionsPostsTable::class)
            ->call('resolveDataTableBulkConfirmMessage', 'posts', 'archive', [$post->id])
            ->assertForbidden();
    }

    public function test_a_bulk_action_that_keeps_the_selection_does_not_reset_it(): void
    {
        Post::create(['title' => 'First']);

        $html = html_entity_decode(Livewire::test(BulkOptionsPostsTable::class)->html(), ENT_QUOTES);

        $this->assertStringContainsString("runDataTableBulkAction('posts', 'touch')), false)", $html);
        $this->assertStringContainsString("runDataTableBulkAction('posts', 'delete')).then(() => resetSelection())", $html);
    }

    public function test_a_selection_limit_below_the_matching_rows_is_said_in_the_bulk_bar(): void
    {
        foreach (range(1, 4) as $i) {
            Post::create(['title' => "Post {$i}"]);
        }

        $html = Livewire::test(BulkOptionsPostsTable::class)->html();

        $this->assertStringContainsString("The 4 results can't all be selected at once: at most 3 can.", html_entity_decode($html, ENT_QUOTES));
    }
}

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
