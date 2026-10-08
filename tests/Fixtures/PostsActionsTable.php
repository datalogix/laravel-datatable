<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
use Livewire\Component;

class PostsActionsTable extends Component
{
    use InteractsWithDataTable;

    public function actionsTable(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->searchable())
            ->action(
                Action::make('approve')
                    ->call('approvePost')
                    ->visible(fn (Post $row): bool => ! $row->is_admin)
            )
            ->action(
                Action::make('forbidden')
                    ->call('forbiddenAction')
                    ->visible(false)
            )
            ->bulkAction(
                BulkAction::make('delete')
                    ->call('deleteSelected')
                    ->confirm('Are you sure you want to delete these records?')
            )
            ->bulkAction(
                BulkAction::make('export')
                    ->call('exportSelected')
            );
    }

    public function approvePost(Post $post): void
    {
        $post->update(['slug' => 'approved']);
    }

    public function forbiddenAction(Post $post): void
    {
        $post->update(['slug' => 'should-not-happen']);
    }

    public function deleteSelected(Collection $records): int
    {
        $count = $records->count();

        $records->each(fn (Post $post) => $post->delete());

        return $count;
    }

    public function exportSelected(Collection $records): int
    {
        return $records->count();
    }

    public function render()
    {
        return view('fixtures::posts-actions-table');
    }
}
