<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithHiddenColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutColumnToggle;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Js;
use Livewire\Livewire;

/**
 * Showing and hiding columns (the state, the header cells, the rows, what is kept in the browser) is done by the
 * table of tallkit; the data table has the menu that toggles them, the filter row (its cells are its own) and the
 * clearing of a filter whose column is hidden.
 */
class DataTableColumnVisibilityTest extends TestCase
{
    use ComparesTallKitColumnAttributes;

    public function test_the_columns_toggle_is_rendered_with_a_checkbox_for_every_column(): void
    {
        config(['datatable.column_toggle' => true]);

        Livewire::test(PostsTable::class)
            ->assertSeeHtml('<tk:menu.submenu icon="view-column" label="Columns">')
            ->assertSeeHtml('x-model="visibleColumns['.Js::from('title').']"')
            ->assertSeeHtml('x-model="visibleColumns['.Js::from('slug').']"');
    }

    public function test_the_table_is_told_whether_columns_can_be_toggled(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml(':toggleable="$builder->hasColumnToggle()"');
    }

    public function test_a_table_with_only_the_columns_toggle_still_offers_a_reset(): void
    {
        config(['datatable.column_toggle' => true, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_pinnable' => false]);

        Livewire::test(PostsTable::class)
            ->assertSeeHtml('label="Reset columns"')
            ->assertSeeHtml('x-on:click="columnReset()"');
    }

    public function test_the_menu_reaches_the_state_of_the_table_that_sits_inside_the_data_table(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml('get visibleColumns() {')
            ->assertSeeHtml('this.table = container?.hasAttribute(\'x-data\') ? Alpine.$data(container) : null');
    }

    public function test_the_table_events_are_passed_on_to_the_data_table(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml("'x-on:ready' => '\$dispatch(\\'table-ready\\')'")
            ->assertSeeHtml("'x-on:column-toggled' => '\$dispatch(\\'table-column-visibility\\', \$event.detail)'");
    }

    public function test_a_column_marked_hidden_is_hidden_in_the_header_and_the_rows_from_the_start(): void
    {
        Livewire::test(PostsTableWithHiddenColumn::class)
            ->assertSeeHtml(':hidden="$column->isHidden()"');
    }

    public function test_preparing_the_export_still_offers_the_column_hidden_on_screen(): void
    {
        Livewire::test(PostsTableWithHiddenColumn::class)
            ->call('prepareDataTableExport', 'posts')
            ->assertSet('dataTableExportColumns', ['title', 'slug']);
    }

    public function test_every_cell_of_the_column_filter_row_carries_its_column_key_and_follows_its_visibility(): void
    {
        config(['datatable.column_toggle' => true]);

        $component = Livewire::test(PostsTableWithFilterableColumn::class);

        foreach (['title', 'slug'] as $column) {
            $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes($column, toggleable: true)));
        }
    }

    public function test_a_table_without_filterable_columns_renders_no_filter_row(): void
    {
        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('class="p-3 **:data-tallkit-label:sr-only"');
    }

    public function test_the_filter_row_hides_itself_once_none_of_its_filters_is_visible(): void
    {
        config(['datatable.column_toggle' => true]);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSeeHtml('<tr x-bind:hidden="! '.Js::from(['slug']).'.some((name) => ! isColumnHidden(name))">');
    }

    public function test_hiding_a_column_clears_its_filter_through_the_state_path_of_that_filter(): void
    {
        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSeeHtml('columnFilterModels: '.Js::from(['slug' => 'dataTableStates.posts.filters.slug']))
            ->assertSeeHtml('x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"')
            ->assertSeeHtml('if (! change.visible && model) this.clearColumnFilter(model)');
    }

    public function test_a_table_without_filterable_columns_has_no_filter_to_clear(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml('columnFilterModels: []');
    }

    public function test_resetting_a_column_filter_to_an_empty_string_brings_every_row_back(): void
    {
        Post::create(['title' => 'Alpha post', 'slug' => 'alpha']);
        Post::create(['title' => 'Beta post', 'slug' => 'beta']);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->set('dataTableStates.posts.filters.slug', 'alpha')
            ->assertSee('Alpha post')
            ->assertDontSee('Beta post')
            ->set('dataTableStates.posts.filters.slug', '')
            ->assertSee('Alpha post')
            ->assertSee('Beta post');
    }

    public function test_the_columns_toggle_can_be_disabled_per_table(): void
    {
        Livewire::test(PostsTableWithoutColumnToggle::class)
            ->assertDontSeeHtml('<tk:menu.submenu icon="view-column"')
            ->assertDontSeeHtml('x-model="visibleColumns[');
    }

    public function test_the_columns_toggle_can_be_disabled_through_config(): void
    {
        config(['datatable.column_toggle' => false]);

        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('<tk:menu.submenu icon="view-column"')
            ->assertDontSeeHtml('x-model="visibleColumns[');
    }

    public function test_without_the_toggle_the_filter_row_does_not_follow_the_visibility(): void
    {
        config(['datatable.column_toggle' => false]);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertDontSeeHtml('isColumnHidden');
    }

    public function test_the_data_table_waits_for_the_table_before_showing_it(): void
    {
        Livewire::test(PostsTable::class)
            ->assertSeeHtml('x-on:table-ready.stop="ready = true"');
    }
}
