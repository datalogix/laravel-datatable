<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * A data table with the three columns the package adds around the user's (expand, select-all and actions), a
 * filterable column and one that is not, used to prove the header and the filter row keep a cell for each of them.
 */
class PostsTableWithFixedColumns extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->filterable())
            ->column(NumberColumn::make('id'))
            ->action(Action::show()->url(fn (Post $post) => "/posts/{$post->id}"))
            ->bulkAction(BulkAction::delete()->call('deleteSelected'))
            ->expandable(fn () => 'expanded');
    }

    public function deleteSelected(Collection $records): void {}

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
