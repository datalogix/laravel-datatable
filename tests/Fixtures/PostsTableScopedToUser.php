<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

/**
 * Everything here depends on who is logged in: only a logged-in user may export or import, and the
 * table only lists posts whose title starts with that user's name. Used to check that a queued job
 * runs as the user who started it.
 */
class PostsTableScopedToUser extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->modifyQueryUsing(fn ($query) => $query->where('title', 'like', auth()->user()?->getAttribute('name').'%'))
            ->column(TextColumn::make('title'))
            ->exportable(fn ($config) => $config->async(1)->authorize(fn () => auth()->check()))
            ->importable(fn ($config) => $config->async(1)->authorize(fn () => auth()->check()));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
