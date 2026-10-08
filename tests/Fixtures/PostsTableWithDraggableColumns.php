<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table that lets the user reorder its columns by dragging their handles,
 * used to prove the x-sort wiring and the client-side order state are rendered.
 */
class PostsTableWithDraggableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hide())
            ->columnDraggable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
