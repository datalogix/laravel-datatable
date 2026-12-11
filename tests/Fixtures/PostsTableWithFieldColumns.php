<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\CheckboxColumn;
use Datalogix\DataTable\Columns\InputColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A text field on "title" (10 characters at most), a checkbox on "is_admin" and stars on "slug" given from the
 * table, to drive updateDataTableCell() through the other editable columns.
 */
class PostsTableWithFieldColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(InputColumn::make('title')->rules('max:10'))
            ->column(CheckboxColumn::make('is_admin'))
            ->column(RatingColumn::make('slug')->max(3)->editable());
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
