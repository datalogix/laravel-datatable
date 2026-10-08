<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table with a column filter row, used to prove that every cell of that
 * row (filterable or not) is bound to its column's visibility and key, so the
 * row hides and reorders together with the header and the body.
 */
class PostsTableWithFilterableColumn extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->filterable());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
