<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A single table made with make(name: ''): its state sits at the root of dataTableStates and of the
 * URL (?search=...), and its export files are named after its key.
 */
class FlatNamePostsTable extends Component
{
    use InteractsWithDataTable;

    public function flatTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: '')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable())
            ->column(TextColumn::make('slug')->sortable())
            ->filter(SelectFilter::make('slug')->options(['flat-slug' => 'Flat slug']))
            ->perPage(5)
            ->perPageOptions([5, 10, 15])
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::flat-name-posts-table');
    }
}
