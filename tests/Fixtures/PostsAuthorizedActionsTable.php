<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Actions guarded by authorize() (a post titled "Locked" may not be touched), and a selection capped
 * at two records.
 */
class PostsAuthorizedActionsTable extends Component
{
    use InteractsWithDataTable;

    public function actionsTable(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->maxSelection(2)
            ->action(
                Action::make('publish')
                    ->call('publishPost')
                    ->authorize(fn (Post $row): bool => $row->title !== 'Locked')
            )
            ->bulkAction(
                BulkAction::make('archive')
                    ->call('archiveSelected')
                    ->confirm(fn (Collection $records) => "Archive {$records->count()}?")
                    ->authorize(fn (Collection $records): bool => $records->doesntContain('title', 'Locked'))
            );
    }

    public function publishPost(Post $post): void
    {
        $post->update(['slug' => 'published']);
    }

    public function archiveSelected(Collection $records): int
    {
        $records->each(fn (Post $post) => $post->update(['slug' => 'archived']));

        return $records->count();
    }

    public function render()
    {
        return view('fixtures::posts-actions-table');
    }
}
