<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A data table whose "slug" column starts hidden by default, used to prove
 * that the column visibility toggle honors Column::hide() as the default
 * visible state while still exposing the column for the user to reveal it,
 * and that it stays exportable regardless of the on-screen default.
 */
class PostsTableWithHiddenColumn extends Component
{
    use InteractsWithDataTable;
    use WithFileUploads;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hide())
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
