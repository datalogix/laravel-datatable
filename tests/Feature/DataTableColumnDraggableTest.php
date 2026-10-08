<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDraggableColumns;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * Reordering itself (the grip, x-sort, the order kept in the browser) is done by the table of tallkit; what the
 * data table decides is whether it is on, and it hands that to the table.
 */
class DataTableColumnDraggableTest extends TestCase
{
    public function test_columns_are_not_draggable_when_disabled_through_config(): void
    {
        config(['datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_toggle' => false]);

        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('label="Reset columns"')
            ->assertDontSeeHtml('x-on:click="columnReset()"');
    }

    public function test_a_draggable_table_offers_to_reset_the_order_from_the_settings_menu(): void
    {
        config(['datatable.column_resizable' => false]);

        Livewire::test(PostsTableWithDraggableColumns::class)
            ->assertSeeHtml('label="Reset columns"')
            ->assertSeeHtml('x-on:click="columnReset()"');
    }

    public function test_the_header_cells_are_the_row_the_table_lets_the_columns_be_dragged_from(): void
    {
        Livewire::test(PostsTableWithDraggableColumns::class)
            ->assertSeeHtml('<tk:table.columns.row>')
            ->assertSeeHtml(':draggable="$draggable && $builder->isColumnDraggable($column)"');
    }

    public function test_the_table_is_told_whether_columns_can_be_dragged_and_where_to_keep_the_order(): void
    {
        Livewire::test(PostsTableWithDraggableColumns::class)
            ->assertSeeHtml(':draggable="$builder->hasColumnDraggable()"')
            ->assertSeeHtml(':persist="$livewire->dataTableStorageKey($builder)"');
    }

    public function test_columns_can_be_made_draggable_through_config(): void
    {
        config(['datatable.column_draggable' => true, 'datatable.column_resizable' => false]);

        Livewire::test(PostsTable::class)
            ->assertSeeHtml('label="Reset columns"');
    }
}
