<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table where the user can pin columns: title starts pinned (so the user can unpin it), slug can be
 * pinned, is_admin opts out. Only slug has a filter: the filter row (plain HTML) still has a cell under every
 * column, and shows what each gets.
 */
class PostsTableWithPinnableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sticky())
            ->column(TextColumn::make('slug')->filterable())
            ->column(TextColumn::make('is_admin')->pinnable(false))
            ->pinnableColumns();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
