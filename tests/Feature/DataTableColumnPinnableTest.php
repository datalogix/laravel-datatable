<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithPinnableColumns;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Js;
use Livewire\Livewire;

/**
 * Pinning itself (the pin button, the offsets, what is kept in the browser) is done by the table of tallkit; what
 * the data table decides is whether the user can pin, which columns, and which start pinned, and it hands that to
 * the table.
 */
class DataTableColumnPinnableTest extends TestCase
{
    public function test_the_table_is_told_whether_columns_can_be_pinned(): void
    {
        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml(':pinnable="$builder->hasColumnPinnable()"');
    }

    public function test_each_header_and_body_cell_is_told_whether_its_column_can_be_pinned(): void
    {
        Post::create(['title' => 'Hello', 'slug' => 'hello']);

        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml(':pinnable="$pinnable && $builder->isColumnPinnable($column)"')
            ->assertSeeHtml(':pinnable="$hasPinnableColumns && $builder->isColumnPinnable($column)"');
    }

    public function test_the_user_can_not_pin_columns_unless_the_table_or_a_column_says_so(): void
    {
        config(['datatable.column_pinnable' => false, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_toggle' => false]);

        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('label="Reset columns"')
            ->assertDontSeeHtml('x-bind:data-column-pinned');
    }

    public function test_columns_can_be_made_pinnable_through_config(): void
    {
        config(['datatable.column_pinnable' => true, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false]);

        Livewire::test(PostsTable::class)
            ->assertSeeHtml('label="Reset columns"');
    }

    public function test_the_settings_menu_resets_the_pins_too(): void
    {
        config(['datatable.column_draggable' => false, 'datatable.column_resizable' => false]);

        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml('label="Reset columns"')
            ->assertSeeHtml('x-on:click="columnReset()"');
    }

    public function test_the_filter_row_cell_of_a_pinnable_column_follows_the_pin_of_its_column(): void
    {
        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml('<td class="p-3 **:data-tallkit-label:sr-only" style="left: var(--tk-column-left-slug, 0px);" data-column-key="slug" x-bind:data-column-pinned="isColumnPinned('.Js::from('slug').')">');
    }

    public function test_the_filter_row_cell_of_a_column_that_starts_pinned_is_pinned_from_the_start_and_can_be_unpinned(): void
    {
        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml('<td class="p-3 **:data-tallkit-label:sr-only" style="left: var(--tk-column-left-title, 0px);" data-column-key="title" data-column-sticky="left" data-column-pinned="data-column-pinned" x-bind:data-column-pinned="isColumnPinned('.Js::from('title').')">');
    }

    public function test_the_filter_row_cell_of_a_column_that_opts_out_of_pinning_is_never_pinned(): void
    {
        Livewire::test(PostsTableWithPinnableColumns::class)
            ->assertSeeHtml('<td class="p-3 **:data-tallkit-label:sr-only" data-column-key="is_admin">');
    }
}
