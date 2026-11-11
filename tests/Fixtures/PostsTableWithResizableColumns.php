<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table whose columns can be resized, with the three fixed columns
 * (expand, select-all and actions) present, used to prove the colgroup and the
 * client-side width state are rendered around them.
 */
class PostsTableWithResizableColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->hide())
            ->action(Action::show()->call('show'))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'))
            ->expandable(fn ($row) => 'expanded')
            ->columnResizable();
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
