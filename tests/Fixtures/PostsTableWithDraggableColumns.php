<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table whose columns can be dragged (slug starts hidden), used to prove
 * the table and its header cells are told so and the settings menu offers a reset.
 */
class PostsTableWithDraggableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hidden())
            ->draggableColumns();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
