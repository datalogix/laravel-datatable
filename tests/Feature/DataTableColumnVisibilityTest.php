<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Support\DataTableScript;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFixedColumns;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithHiddenColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithoutColumnToggle;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Support\Js;
use Livewire\Livewire;

uses(TestCase::class, ComparesTallKitColumnAttributes::class, RendersTallKitStubs::class);

test('the columns toggle is rendered with a checkbox for every column', function () {
    config(['datatable.toggleable_columns' => true]);

    Livewire::test(PostsTable::class)
        ->assertSeeHtml('<tk:menu.submenu icon="view-column" label="Columns">')
        ->assertSeeHtml('x-model="visibleColumns['.Js::from('title').']"')
        ->assertSeeHtml('x-model="visibleColumns['.Js::from('slug').']"');
});

test('the table is told whether columns can be toggled', function () {
    $this->assertDoesNotMatchRegularExpression('/<tk:table [^>]*\btoggleable=/', columnVisibilityHtml(PostsTable::class));

    config(['datatable.toggleable_columns' => true]);

    expect(columnVisibilityHtml(PostsTable::class))->toMatch('/<tk:table [^>]*\btoggleable="toggleable"/');
});

test('a table with only the columns toggle still offers a reset', function () {
    config(['datatable.toggleable_columns' => true, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.pinnable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertSeeHtml('label="Reset columns"')
        ->assertSeeHtml('x-on:click="columnReset()"');
});

test('the menu reaches the state of the table that sits inside the data table', function () {
    expect(DataTableScript::contents())
        ->toContain('get visibleColumns() {')
        ->toContain('this.table = container?.hasAttribute(\'x-data\') ? window.Alpine.$data(container) : null');
});

test('the table events are passed on to the data table', function () {
    $html = columnVisibilityHtml(PostsTable::class);

    expect($html)->toMatch('/<tk:table [^>]*\bx-on:ready="\$dispatch\(\'table-ready\'\)"/');
    expect($html)->toMatch('/<tk:table [^>]*\bx-on:column-toggled="\$dispatch\(\'table-column-visibility\', \$event.detail\)"/');
});

test('a column marked hidden is hidden in the header and the rows from the start', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $html = columnVisibilityHtml(PostsTableWithHiddenColumn::class);

    expect($html)->toMatch('/<tk:table.column name="slug"[^>]* hidden="hidden"/');
    expect($html)->toMatch('/<tk:table.cell wire:key="cell-1-slug"[^>]* hidden="hidden"/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table.column name="title"[^>]* hidden=/', $html);
    $this->assertDoesNotMatchRegularExpression('/<tk:table.cell wire:key="cell-1-title"[^>]* hidden=/', $html);
});

test('preparing the export still offers the column hidden on screen', function () {
    Livewire::test(PostsTableWithHiddenColumn::class)
        ->call('prepareDataTableExport', 'posts')
        ->assertSet('dataTableExportColumns', ['title', 'slug']);
});

test('every cell of the column filter row carries its column key and follows its visibility', function () {
    config(['datatable.toggleable_columns' => true]);

    $component = Livewire::test(PostsTableWithFilterableColumn::class);

    foreach (['title', 'slug'] as $column) {
        $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes($column, toggleable: true)));
    }
});

test('a table without filterable columns renders no filter row', function () {
    Livewire::test(PostsTable::class)
        ->assertDontSeeHtml('**:data-tallkit-legend:sr-only');
});

test('the filter row hides itself once none of its filters is visible', function () {
    config(['datatable.toggleable_columns' => true]);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSeeHtml('<tr x-bind:hidden="! '.Js::from(['slug']).'.some((name) => ! isColumnHidden(name))">');
});

test('hiding a column clears its filter through the state path of that filter', function () {
    $html = Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertSeeHtml('x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"')
        ->html();

    expect($this->dataTableConfig($html)['columnFilterModels'])->toBe(['slug' => 'dataTableStates.posts.filters.slug'])
        ->and(DataTableScript::contents())->toContain('if (!change.visible && model) this.clearColumnFilter(model)');
});

test('a table without filterable columns has no filter to clear', function () {
    // An object even when empty: the script looks the columns up by name.
    $html = Livewire::test(PostsTable::class)->html();

    expect($this->dataTableConfig($html)['columnFilterModels'])->toBe([])
        ->and($html)->toContain('\\u0022columnFilterModels\\u0022:{}');
});

test('resetting a column filter to an empty string brings every row back', function () {
    Post::create(['title' => 'Alpha post', 'slug' => 'alpha']);
    Post::create(['title' => 'Beta post', 'slug' => 'beta']);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->set('dataTableStates.posts.filters.slug', 'alpha')
        ->assertSee('Alpha post')
        ->assertDontSee('Beta post')
        ->set('dataTableStates.posts.filters.slug', '')
        ->assertSee('Alpha post')
        ->assertSee('Beta post');
});

test('the columns toggle can be disabled per table', function () {
    config(['datatable.toggleable_columns' => true]);

    Livewire::test(PostsTableWithoutColumnToggle::class)
        ->assertDontSeeHtml('<tk:menu.submenu icon="view-column"')
        ->assertDontSeeHtml('x-model="visibleColumns[')
        ->assertDontSeeHtml('toggleable=');
});

test('the columns toggle can be disabled through config', function () {
    config(['datatable.toggleable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertDontSeeHtml('<tk:menu.submenu icon="view-column"')
        ->assertDontSeeHtml('x-model="visibleColumns[');
});

test('without the toggle the filter row does not follow the visibility', function () {
    config(['datatable.toggleable_columns' => false]);

    Livewire::test(PostsTableWithFilterableColumn::class)
        ->assertDontSeeHtml('isColumnHidden');
});

test('the data table waits for the table before showing it', function () {
    Livewire::test(PostsTable::class)
        ->assertSeeHtml('x-on:table-ready.stop="ready = true"');
});

test('the filter row starts hidden when every filterable column does', function () {
    expect(columnVisibilityHtml(PostsTableWithHiddenFilterableColumn::class))->toMatch('/<tr hidden="hidden">\s*<td class="p-3/');
    $this->assertDoesNotMatchRegularExpression('/<tr hidden="hidden">\s*<td class="p-3/', columnVisibilityHtml(PostsTableWithFilterableColumn::class));
});

test('the filter row keeps a cell for the expand select and actions columns', function () {
    $html = columnVisibilityHtml(PostsTableWithFixedColumns::class);

    expect($html)->toMatch('/<tr\s*>\s*<td><\/td>\s*<td>\x{a0}<\/td>\s*<td class="p-3/u');
    expect($html)->toMatch('/<td class="p-3[^>]*data-tallkit-column-key="id"[^>]*>\s*<\/td>\s*<tk:table.cell sticky="sticky" \/>\s*<\/tr>/');
});

test('the filter row input writes into the tables own state', function () {
    $this->assertStringContainsString('wire:model.live.debounce.300ms="dataTableStates.posts.filters.slug"', columnVisibilityHtml(PostsTableWithFilterableColumn::class));
});

test('a filter input spins while its filter or the filters bag updates', function () {
    $this->assertStringContainsString(
        'loading:wire:target="dataTableStates.posts.filters.slug,dataTableStates.posts.filters"',
        columnVisibilityHtml(PostsTableWithFilterableColumn::class),
    );
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped, so a pattern can follow
 * one tag to the next.
 */
function columnVisibilityHtml(string $component): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode(Livewire::test($component)->html(), ENT_QUOTES));
}

class PostsTableWithHiddenFilterableColumn extends PostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title'))
            ->column(TextColumn::make('slug')->filterable()->hidden());
    }
}
