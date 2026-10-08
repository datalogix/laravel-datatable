<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\FlatNamePostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Js;
use Livewire\Livewire;

/**
 * "Clear filters" undoes whatever isn't the builder's own declared default (sorts, page, per-page, search,
 * filters) — the same state that also lives in the session (see [[project-session-state-persistence]]),
 * so it only shows up once there's actually something to clear. It's a standalone button next to the
 * per-page select (not tucked into the "..." settings menu): active filters need a fast, obvious way out,
 * not a submenu hunt.
 */
class DataTableClearFiltersTest extends TestCase
{
    public function test_no_clear_filters_button_at_the_default_state(): void
    {
        Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertDontSeeHtml('tooltip="Clear filters"');
    }

    public function test_a_table_with_no_other_settings_still_offers_clear_filters_once_a_filter_is_set(): void
    {
        config(['datatable.column_toggle' => false, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_pinnable' => false]);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->set('dataTableStates.posts.filters.slug', 'hello')
            ->assertSeeHtml('tooltip="Clear filters"')
            ->assertSeeHtml('wire:click="resetNamedDataTableFilters('.Js::from('posts').')"');
    }

    public function test_clear_filters_does_not_depend_on_the_settings_menu_being_present(): void
    {
        config(['datatable.column_toggle' => false, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_pinnable' => false]);

        Livewire::test(PostsTableWithFilterableColumn::class)
            ->set('dataTableStates.posts.filters.slug', 'hello')
            ->assertSeeHtml('tooltip="Clear filters"')
            ->assertDontSeeHtml('wire:target="prepareDataTableExport"');
    }

    public function test_clear_filters_puts_the_filter_page_and_per_page_back_to_their_defaults(): void
    {
        Livewire::test(PostsTableWithFilterableColumn::class)
            ->set('dataTableStates.posts.filters.slug', 'hello')
            ->call('pageNamedDataTableBy', 'posts', 2)
            ->set('dataTableStates.posts.perPage', 30)
            ->call('resetNamedDataTableFilters', 'posts')
            ->assertSet('dataTableStates.posts.filters', [])
            ->assertSet('dataTableStates.posts.page', 1)
            ->assertSet('dataTableStates.posts.perPage', 15)
            // filters clears to [] (blank -> data_forget, like every other clearing path in this trait),
            // but page/perPage reset to an explicit 1/15 — 1 and 15 are real values, not "blank", to
            // is_numeric()/blank() the same as calling pageNamedDataTableBy(key, 1) by hand. Necessary,
            // not just how it happens to work: dataTableStates must stay non-empty after a reset, or the
            // next resolveDataTableState() would see a "fresh" [] and pull the (not yet overwritten)
            // stale session value right back in.
            ->assertSet('filters', [])
            ->assertSet('page', ['posts' => 1])
            ->assertSet('perPage', ['posts' => 15]);
    }

    public function test_clearing_filters_also_overwrites_the_stale_session_value_on_the_next_resolve(): void
    {
        session([$this->dataTableSessionKey(PostsTableWithFilterableColumn::class) => ['filters' => ['slug' => 'from-session'], 'page' => 3]]);

        // First render restores from the session (nothing set yet in this tab).
        $test = Livewire::test(PostsTableWithFilterableColumn::class)
            ->assertSet('dataTableStates.posts.filters', ['slug' => 'from-session']);

        $test->call('resetNamedDataTableFilters', 'posts');

        // A render right after resetNamedDataTableFilters() is what writes the cleared state to the
        // session (resolveDataTableState() runs on every render); Livewire::test triggers one per call.
        $this->assertSame([], session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.filters'));
        $this->assertSame(1, session($this->dataTableSessionKey(PostsTableWithFilterableColumn::class).'.page'));
    }

    public function test_clear_filters_works_on_a_table_with_an_explicitly_empty_name(): void
    {
        Livewire::test(FlatNamePostsTable::class)
            ->set('dataTableStates.filters.slug', 'flat-slug')
            ->call('resetNamedDataTableFilters', 'flatTable')
            ->assertSet('dataTableStates.filters', [])
            ->assertSet('dataTableStates.page', 1)
            ->assertSet('dataTableStates.perPage', 5);
    }

    public function test_a_table_at_its_default_state_offers_neither_clear_filters_nor_reset_columns(): void
    {
        // PostsTable is exportable/importable, so the "..." menu itself still renders regardless — this
        // only checks the two items that are gated on column-layout/state, not the menu's own presence.
        config(['datatable.column_toggle' => false, 'datatable.column_draggable' => false, 'datatable.column_resizable' => false, 'datatable.column_pinnable' => false]);

        Livewire::test(PostsTable::class)
            ->assertDontSeeHtml('tooltip="Clear filters"')
            ->assertDontSeeHtml('label="Reset columns"');
    }
}
