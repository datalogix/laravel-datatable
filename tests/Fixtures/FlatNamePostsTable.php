<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * A table built with an explicitly empty name (as opposed to PostsTable's
 * auto-derived, but still truthy, name). This is the only way to reach the
 * "flat"/unnamed branches of the query-string syncing trait methods through
 * a real DataTableBuilder, since an auto-derived name is never itself falsy.
 */
class FlatNamePostsTable extends Component
{
    use InteractsWithDataTable;

    public function flatTable(): DataTableBuilder
    {
        return DataTableBuilder::make(name: '')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable())
            ->column(TextColumn::make('slug')->filterable())
            ->filter(SelectFilter::make('slug')->options(['flat-slug' => 'Flat slug']))
            ->perPage(5)
            ->perPageOptions([5, 10, 15]);
    }

    public function render()
    {
        return view('fixtures::flat-name-posts-table');
    }
}
