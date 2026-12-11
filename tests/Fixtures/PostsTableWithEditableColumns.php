<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\SelectColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A switch on "is_admin" that only a title other than "Guarded" lets anyone flip, and a select on "slug" that a
 * "Locked" row doesn't offer, to drive updateDataTableCell().
 */
class PostsTableWithEditableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(ToggleColumn::make('is_admin')->authorize(fn (Post $post, bool $value) => $post->title !== 'Guarded'))
            ->column(SelectColumn::make('slug')->options(['draft' => 'Draft', 'live' => 'Live'])->editable(fn (Post $post) => $post->title !== 'Locked'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
