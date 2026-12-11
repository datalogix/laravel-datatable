<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Exposes its data table builder as a Livewire #[Computed] property (accessed
 * as `$component->posts`, not called as `$component->posts()`), used to prove
 * that DataTableBuilderResolver correctly detects and reads computed
 * properties instead of attempting a direct method call. $builds counts how
 * many times the builder is built; reset it around the assertion.
 */
class ComputedPostsTable extends Component
{
    use InteractsWithDataTable;

    public static int $builds = 0;

    #[Computed]
    public function posts(): DataTableBuilder
    {
        static::$builds++;

        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->exportable();
    }

    public function render()
    {
        return view('fixtures::computed-posts-table');
    }
}
