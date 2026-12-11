<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * The table the browser tests drive: a switch on "is_admin" a "Guarded" row refuses, and bulk actions with a fixed
 * confirm (archive), a confirm the server writes from the selection (flag) and one that keeps the selection (touch).
 */
class BrowserPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->column(ToggleColumn::make('is_admin')->authorize(fn (Post $post, bool $value) => $post->title !== 'Guarded'))
            ->bulkAction(BulkAction::make('archive')->confirm('Archive the selected posts?')->handleUsing(fn (Collection $posts) => $this->mark($posts, 'archived')))
            ->bulkAction(BulkAction::make('flag')->confirm(fn (Collection $posts) => "Flag {$posts->count()} posts?")->handleUsing(fn (Collection $posts) => $this->mark($posts, 'flagged')))
            ->bulkAction(BulkAction::make('touch')->keepSelection()->handleUsing(fn (Collection $posts) => $this->mark($posts, 'touched')))
            ->exportable();
    }

    private function mark(Collection $posts, string $slug): void
    {
        $posts->each(fn (Post $post) => $post->update(['slug' => $slug]));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
