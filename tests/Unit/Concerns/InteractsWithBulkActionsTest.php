<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

class InteractsWithBulkActionsTest extends TestCase
{
    public function test_has_bulk_actions_is_false_by_default_and_true_once_one_is_registered(): void
    {
        $builder = DataTableBuilder::make(key: 'bulk-actions-none')->for(Post::class);

        $this->assertFalse($builder->hasBulkActions());

        $builder->bulkAction(BulkAction::delete()->call('deleteSelected'));

        $this->assertTrue($builder->hasBulkActions());
    }

    public function test_bulk_actions_all_hidden_from_the_user_leave_nothing_to_select_rows_for(): void
    {
        $builder = DataTableBuilder::make(key: 'bulk-actions-hidden')
            ->for(Post::class)
            ->bulkAction(BulkAction::delete()->call('deleteSelected')->hidden());

        $this->assertFalse($builder->hasBulkActions());

        $builder->bulkAction(BulkAction::make('archive')->call('archive')->visible(fn () => true));

        $this->assertTrue($builder->hasBulkActions());
    }

    public function test_a_bulk_action_with_nothing_to_do_leaves_nothing_to_select_rows_for(): void
    {
        config(['app.debug' => false]);

        $builder = DataTableBuilder::make(key: 'bulk-actions-noop')
            ->for(Post::class)
            ->bulkAction(BulkAction::make('noop'));

        $this->assertSame([], $builder->visibleBulkActions());
        $this->assertFalse($builder->hasBulkActions());
    }

    public function test_visible_bulk_actions_lists_the_ones_the_user_can_run_in_their_order(): void
    {
        $builder = DataTableBuilder::make(key: 'bulk-actions-visible')
            ->for(Post::class)
            ->bulkAction($archive = BulkAction::make('archive')->call('archive'))
            ->bulkAction(BulkAction::make('hidden')->call('hidden')->hidden())
            ->bulkAction($publish = BulkAction::make('publish')->call('publish'));

        $this->assertSame([$archive, $publish], $builder->visibleBulkActions());
    }

    public function test_find_bulk_action_returns_the_matching_action(): void
    {
        $delete = BulkAction::delete();

        $builder = DataTableBuilder::make(key: 'bulk-actions-find')
            ->for(Post::class)
            ->bulkAction($delete);

        $this->assertSame($delete, $builder->findBulkAction('delete'));
    }

    public function test_find_bulk_action_returns_null_when_not_found(): void
    {
        $builder = DataTableBuilder::make(key: 'bulk-actions-find-missing')
            ->for(Post::class)
            ->bulkAction(BulkAction::delete());

        $this->assertNull($builder->findBulkAction('missing'));
    }

    public function test_bulk_actions_returns_all_registered_actions(): void
    {
        $delete = BulkAction::delete();

        $builder = DataTableBuilder::make(key: 'bulk-actions-list')
            ->for(Post::class)
            ->bulkAction($delete);

        $this->assertSame([$delete], $builder->bulkActions());
    }

    public function test_two_bulk_actions_by_the_same_name_are_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table already has a bulk action named [delete]. Give each bulk action its own name.');

        DataTableBuilder::make(key: 'bulk-duplicate')->bulkAction(BulkAction::delete())->bulkAction(BulkAction::make('delete'));
    }

    public function test_a_bulk_action_can_be_hidden_with_a_boolean_or_a_closure(): void
    {
        $this->assertTrue(BulkAction::make('archive')->isVisible());
        $this->assertFalse(BulkAction::make('archive')->hidden()->isVisible());
        $this->assertTrue(BulkAction::make('archive')->hidden()->visible()->isVisible());
        $this->assertFalse(BulkAction::make('archive')->visible(fn (BulkAction $action) => $action->name() !== 'archive')->isVisible());
        $this->assertFalse(BulkAction::make('archive')->hidden(fn (BulkAction $action) => true)->isVisible());
    }

    public function test_a_bulk_action_clears_the_selection_unless_told_to_keep_it(): void
    {
        $this->assertFalse(BulkAction::make('archive')->keepsSelection());
        $this->assertTrue(BulkAction::make('archive')->keepSelection()->keepsSelection());
    }

    public function test_has_bulk_actions_works_out_the_visible_closures_once_until_an_action_is_added(): void
    {
        $calls = 0;

        $builder = DataTableBuilder::make(key: 'bulk-actions-memo')
            ->for(Post::class)
            ->bulkAction(BulkAction::make('archive')->call('archive')->visible(function () use (&$calls) {
                $calls++;

                return false;
            }));

        $this->assertFalse($builder->hasBulkActions());
        $this->assertFalse($builder->hasBulkActions());
        $this->assertFalse($builder->hasBulkActions());
        $this->assertSame(1, $calls);

        $builder->bulkAction(BulkAction::make('publish')->call('publish'));

        $this->assertTrue($builder->hasBulkActions());
        $this->assertSame(2, $calls);
    }
}
