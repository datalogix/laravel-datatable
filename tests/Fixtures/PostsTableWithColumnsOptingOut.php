<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table where dragging and resizing are on, and each column decides for itself: title is sticky
 * (which also anchors it), slug can be neither dragged nor resized, the others follow the table.
 */
class PostsTableWithColumnsOptingOut extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sticky())
            ->column(TextColumn::make('slug')->draggable(false)->resizable(false))
            ->column(TextColumn::make('is_admin'))
            ->column(TextColumn::make('created_at'))
            ->draggableColumns()
            ->resizableColumns();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
