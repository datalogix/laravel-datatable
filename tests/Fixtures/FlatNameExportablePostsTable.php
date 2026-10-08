<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * An exportable table with an explicitly empty name: its files must still be named after something.
 */
class FlatNameExportablePostsTable extends Component
{
    use InteractsWithDataTable;

    public function flatTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: '')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::flat-name-posts-table');
    }
}
