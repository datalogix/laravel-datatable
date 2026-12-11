<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table with two sticky columns and a filter on the column between them (so the filter row's cells under
 * the sticky ones have no filter), and no opinion about dragging or resizing (the table's defaults apply), used to
 * prove the sticky cells and their offsets are rendered.
 */
class PostsTableWithStickyColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sticky())
            ->column(TextColumn::make('slug')->filterable())
            ->column(TextColumn::make('is_admin')->sticky());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
