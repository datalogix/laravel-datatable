<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithColumnOptions;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithColumnsOptedIn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithStickyColumns;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

/**
 * What each column can do (be dragged, be resized, stay pinned, start hidden) is its own call, and the data table
 * hands it to the table of tallkit column by column. The header and body cells are tallkit components, so what
 * shows here is the call; the filter row is plain HTML, and its cells are checked as they render.
 */
class DataTableColumnOptionsTest extends TestCase
{
    use ComparesTallKitColumnAttributes;

    public function test_each_header_cell_is_given_what_its_column_can_do(): void
    {
        Livewire::test(PostsTableWithColumnOptions::class)
            ->assertSeeHtml(':draggable="$draggable && $builder->isColumnDraggable($column)"')
            ->assertSeeHtml(':resizable="$resizable && $builder->isColumnResizable($column)"')
            ->assertSeeHtml(':sticky="$column->isSticky() ? \'left\' : null"')
            ->assertSeeHtml(':hidden="$column->isHidden()"');
    }

    public function test_each_body_cell_is_given_its_column_and_whether_it_is_pinned_or_hidden(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        Livewire::test(PostsTableWithColumnOptions::class)
            ->assertSeeHtml(':column="$column->name()"')
            ->assertSeeHtml(':sticky="$column->isSticky() ? \'left\' : null"')
            ->assertSeeHtml(':hidden="$column->isHidden()"');
    }

    public function test_dragging_is_handed_to_the_table_when_only_some_columns_opt_in_to_it(): void
    {
        Livewire::test(PostsTableWithColumnsOptedIn::class)
            ->assertSeeHtml(':draggable="$builder->hasColumnDraggable()"')
            ->assertSeeHtml('label="Reset columns"');
    }

    public function test_the_settings_menu_resets_what_the_columns_opted_in_to(): void
    {
        Livewire::test(PostsTableWithColumnsOptedIn::class)
            ->assertSeeHtml('label="Reset columns"')
            ->assertSeeHtml('x-on:click="columnReset()"');
    }

    public function test_a_table_where_only_one_column_opts_in_to_resizing_still_gets_the_layout(): void
    {
        Livewire::test(PostsTableWithColumnsOptedIn::class)
            ->assertSeeHtml('<tk:table.colgroup>');
    }

    public function test_a_table_without_any_column_that_can_be_dragged_or_resized_offers_no_reset(): void
    {
        config(['datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_toggle' => false]);

        Livewire::test(PostsTableWithStickyColumns::class)
            ->assertDontSeeHtml('label="Reset columns"')
            ->assertDontSeeHtml('<tk:table.colgroup>');
    }

    public function test_the_filter_row_cell_of_a_sticky_column_is_pinned_at_the_offset_of_its_column(): void
    {
        $component = Livewire::test(PostsTableWithStickyColumns::class);

        foreach (['title', 'is_admin'] as $column) {
            $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes($column, sticky: 'left')));
        }

        $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes('slug')));
    }

    public function test_the_offset_of_a_pinned_column_is_named_after_its_key(): void
    {
        Livewire::test(PostsTableWithStickyColumns::class)
            ->assertSeeHtml('style="'.$this->tallKitColumnAttributes('title', sticky: 'left')['style'].';"')
            ->assertSeeHtml('style="'.$this->tallKitColumnAttributes('is_admin', sticky: 'left')['style'].';"');
    }

    public function test_a_table_without_sticky_columns_renders_no_pinned_cell(): void
    {
        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml($this->tallKitColumnAttributeName('column-pinned'))
            ->assertDontSeeHtml($this->tallKitColumnAttributeName('column-sticky'));
    }
}
