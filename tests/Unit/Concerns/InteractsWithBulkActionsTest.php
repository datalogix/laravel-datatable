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

        $builder->bulkAction(BulkAction::delete());

        $this->assertTrue($builder->hasBulkActions());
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
}
