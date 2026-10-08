<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use LogicException;

class DataTableSortTest extends TestCase
{
    public function test_a_default_sort_on_a_column_that_is_not_sortable_fails_loudly(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->sort('slug');

        $this->expectException(LogicException::class);

        $builder->apply(DataTableState::fromArray([]));
    }

    public function test_a_default_sort_on_a_sortable_column_is_applied(): void
    {
        $builder = DataTableBuilder::make(name: 'posts')
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable())
            ->sort('title', 'desc');

        $query = $builder->apply(DataTableState::fromArray([]));

        $this->assertStringContainsString('order by "title" desc', strtolower($query->toSql()));
    }
}
