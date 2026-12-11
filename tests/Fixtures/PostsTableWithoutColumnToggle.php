<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table that opts out of the "Columns" visibility toggle, used to prove
 * the trigger is not rendered and no visibility state is persisted client-side.
 */
class PostsTableWithoutColumnToggle extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->toggleableColumns(false);
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
