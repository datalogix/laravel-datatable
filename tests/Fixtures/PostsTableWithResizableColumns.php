<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * A data table whose columns can be resized (slug starts hidden), with the three
 * fixed columns (expand, select-all and actions) present, used to prove the
 * colgroup (one col per column and per fixed column) and the colspan of the
 * cells that span the table.
 */
class PostsTableWithResizableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hidden())
            ->action(Action::show()->url(fn (Post $post) => "/posts/{$post->id}"))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'))
            ->expandable(fn ($row) => 'expanded')
            ->resizableColumns();
    }

    public function deleteSelected(Collection $records): void {}

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
