<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

class MultiplePostsTable extends Component
{
    use InteractsWithDataTable;

    public function firstTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'first')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable())
            ->column(TextColumn::make('slug')->filterable())
            ->filter(SelectFilter::make('slug')->options(['first-slug' => 'First slug']))
            ->perPage(5)
            ->perPageOptions([5, 10, 15]);
    }

    public function secondTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: 'second')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable())
            ->column(TextColumn::make('slug')->filterable())
            ->filter(SelectFilter::make('slug')->options(['second-slug' => 'Second slug']))
            ->perPage(5)
            ->perPageOptions([5, 10, 15]);
    }

    public function render()
    {
        return view('fixtures::multiple-posts-table');
    }
}
