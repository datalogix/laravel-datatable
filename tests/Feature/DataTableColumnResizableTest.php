<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithResizableColumns;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * Resizing itself (the handle, the widths, the fixed layout, the widths kept in the browser) is done by the table
 * of tallkit; what the data table decides is whether it is on, which columns it has, and how far a column can be
 * narrowed, and it hands that to the table.
 */
class DataTableColumnResizableTest extends TestCase
{
    public function test_columns_are_not_resizable_when_disabled_through_config(): void
    {
        config(['datatable.column_resizable' => false, 'datatable.column_draggable' => false, 'datatable.column_toggle' => false]);

        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('<tk:table.colgroup>')
            ->assertDontSeeHtml('label="Reset columns"');
    }

    public function test_a_resizable_table_renders_one_col_per_column(): void
    {
        Livewire::test(PostsTableWithResizableColumns::class)
            ->assertSeeHtml('<tk:table.colgroup>')
            ->assertSeeHtml('<tk:table.col :name="$column->name()" :hidden="$column->isHidden()" />');
    }

    public function test_a_resizable_table_renders_a_col_for_each_fixed_column(): void
    {
        Livewire::test(PostsTableWithResizableColumns::class)
            ->assertSeeHtml('<tk:table.col fixed="expand" />')
            ->assertSeeHtml('<tk:table.col fixed="select" />')
            ->assertSeeHtml('<tk:table.col fixed="actions" />');
    }

    public function test_the_table_is_told_whether_columns_can_be_resized_and_how_far_they_can_be_narrowed(): void
    {
        Livewire::test(PostsTableWithResizableColumns::class)
            ->assertSeeHtml(':resizable="$builder->hasColumnResizable()"')
            ->assertSeeHtml(':column-max-min-width="$builder->getColumnMaxMinWidth() ?? 0"');
    }

    public function test_the_cells_that_span_the_table_follow_the_columns_that_are_shown(): void
    {
        Livewire::test(PostsTableWithResizableColumns::class)
            ->assertSeeHtml('x-bind:colspan');
    }

    public function test_a_resizable_table_offers_to_reset_the_columns_from_the_settings_menu(): void
    {
        Livewire::test(PostsTableWithResizableColumns::class)
            ->assertSeeHtml('label="Reset columns"')
            ->assertSeeHtml('x-on:click="columnReset()"');
    }

    public function test_columns_can_be_made_resizable_through_config(): void
    {
        config(['datatable.column_resizable' => true]);

        Livewire::test(PostsTable::class)
            ->assertSeeHtml('<tk:table.colgroup>');
    }
}
