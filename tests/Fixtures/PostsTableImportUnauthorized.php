<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A data table whose import is always denied by its own ->authorize()
 * callback, used to exercise ImportDataTableJob::handle()'s "no longer
 * authorized" RuntimeException branch.
 */
class PostsTableImportUnauthorized extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->importable(fn ($config) => $config->authorize(fn () => false));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
