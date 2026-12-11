<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithPinnableColumns;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, ComparesTallKitColumnAttributes::class, RendersTallKitStubs::class);

test('the table is told whether columns can be pinned', function () {
    expect(columnPinnableHtml(PostsTableWithPinnableColumns::class))->toMatch('/<tk:table [^>]*\bpinnable="pinnable"/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table [^>]*\bpinnable=/', columnPinnableHtml(PostsTable::class));
});

test('each header and body cell is told whether its column can be pinned', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $html = columnPinnableHtml(PostsTableWithPinnableColumns::class);

    expect($html)->toMatch('/<tk:table.column name="slug"[^>]* pinnable="pinnable"/');
    expect($html)->toMatch('/<tk:table.cell wire:key="cell-1-slug" column="slug" pinnable="pinnable"/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table.column name="is_admin"[^>]* pinnable=/', $html);
    $this->assertDoesNotMatchRegularExpression('/<tk:table.cell wire:key="cell-1-is_admin"[^>]* pinnable=/', $html);
});

test('the user can not pin columns unless the table or a column says so', function () {
    config(['datatable.pinnable_columns' => false, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.toggleable_columns' => false]);

    $html = columnPinnableHtml(PostsTableWithFilterableColumn::class);

    $this->assertStringNotContainsString('label="Reset columns"', $html);

    // The filter row is there, its cells carry their column, and none of them can be pinned.
    foreach (['title', 'slug'] as $column) {
        $this->assertStringContainsString($this->filterCellHtml($this->tallKitColumnAttributes($column)), $html);
    }

    $this->assertStringNotContainsString($this->tallKitColumnAttributeName('column-pinned'), $html);
    $this->assertStringNotContainsString($this->tallKitColumnAttributeName('column-sticky'), $html);
});

test('columns can be made pinnable through config', function () {
    config(['datatable.pinnable_columns' => true, 'datatable.draggable_columns' => false, 'datatable.resizable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertSeeHtml('label="Reset columns"');
});

test('the settings menu resets the pins too', function () {
    config(['datatable.draggable_columns' => false, 'datatable.resizable_columns' => false]);

    Livewire::test(PostsTableWithPinnableColumns::class)
        ->assertSeeHtml('label="Reset columns"')
        ->assertSeeHtml('x-on:click="columnReset()"');
});

test('the filter row cell of a pinnable column follows the pin of its column', function () {
    Livewire::test(PostsTableWithPinnableColumns::class)
        ->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes('slug', pinnable: true)));
});

test('the filter row cell of a column that starts pinned is pinned from the start and can be unpinned', function () {
    Livewire::test(PostsTableWithPinnableColumns::class)
        ->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes('title', sticky: 'left', pinnable: true)));
});

test('the filter row cell of a column that opts out of pinning is never pinned', function () {
    Livewire::test(PostsTableWithPinnableColumns::class)
        ->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes('is_admin')));
});

/**
 * The component as it renders, entities decoded.
 */
function columnPinnableHtml(string $component): string
{
    return html_entity_decode(Livewire::test($component)->html(), ENT_QUOTES);
}
