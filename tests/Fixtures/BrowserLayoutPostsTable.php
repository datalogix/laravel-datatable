<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * The table the browser tests arrange, export from and import into, two rows to a page, its filter in the panel.
 */
class BrowserLayoutPostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('id'))
            ->column(TextColumn::make('title')->searchable())
            ->column(TextColumn::make('slug'))
            ->filter(InputFilter::make('slug'))
            ->collapsibleFilters()
            ->perPage(2)
            ->simplePagination()
            ->draggableColumns()
            ->resizableColumns()
            ->exportable()
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required())->field('slug'));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
