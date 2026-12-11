<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * Expandable rows that count how many times an expansion gets built.
 */
class PostsTableWithExpandableRows extends Component
{
    use InteractsWithDataTable;

    public static int $built = 0;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->expandable(function (Post $post): string {
                static::$built++;

                return "Details of {$post->title}";
            });
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
