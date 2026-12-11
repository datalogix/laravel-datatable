<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table with a filterable column and an actions column, used to prove the
 * actions column is pinned to the right edge (header, rows and filter row) and
 * kept out of the state that reordering, resizing and hiding work on.
 */
class PostsTableWithActionsColumn extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable())
            ->column(TextColumn::make('slug'))
            ->action(Action::show()->url(fn (Post $post) => "/posts/{$post->id}"))
            ->resizableColumns();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
