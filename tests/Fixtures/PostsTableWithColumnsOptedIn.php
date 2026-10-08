<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table where dragging and resizing are off, and only some columns turn them on for themselves.
 */
class PostsTableWithColumnsOptedIn extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->resizable())
            ->column(TextColumn::make('is_admin')->draggable())
            ->column(TextColumn::make('created_at')->draggable())
            ->columnDraggable(false)
            ->columnResizable(false);
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
