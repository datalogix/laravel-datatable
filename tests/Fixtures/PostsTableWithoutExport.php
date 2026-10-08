<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A data table that never calls ->exportable(), used to prove that
 * ExportDataTableJob throws a friendly LogicException (instead of a fatal
 * "call to a member function on null") when it targets a non-exportable
 * data table.
 */
class PostsTableWithoutExport extends Component
{
    use InteractsWithDataTable;
    use WithFileUploads;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug'))
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required()));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
