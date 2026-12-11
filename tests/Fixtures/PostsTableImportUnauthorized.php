<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A posts table whose import authorize() always denies: no import offered, every import call answers 403
 * and the job refuses to run.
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
