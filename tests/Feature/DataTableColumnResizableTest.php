<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithResizableColumns;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('columns are not resizable when disabled through config', function () {
    config(['datatable.resizable_columns' => false, 'datatable.draggable_columns' => false, 'datatable.toggleable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertDontSeeHtml('<tk:table.colgroup>')
        ->assertDontSeeHtml('label="Reset columns"');
});

test('a resizable table renders one col per column', function () {
    $html = columnResizableHtml(PostsTableWithResizableColumns::class);

    $this->assertStringContainsString('<tk:table.colgroup>', $html);
    $this->assertStringContainsString('<tk:table.col name="title" />', $html);
    $this->assertStringContainsString('<tk:table.col name="slug" hidden="hidden" />', $html);
});

test('a resizable table renders a col for each fixed column', function () {
    expect(columnResizableHtml(PostsTableWithResizableColumns::class))->toMatch('/<tk:table.col fixed="expand" \/>\s*<tk:table.col fixed="select" \/>\s*<tk:table.col name="title" \/>\s*<tk:table.col name="slug" hidden="hidden" \/>\s*<tk:table.col fixed="actions" \/>/');
});

test('the table is told whether columns can be resized and how far they can be narrowed', function () {
    config(['datatable.column_min_width_cap' => 250]);

    expect(columnResizableHtml(PostsTableWithResizableColumns::class))->toMatch('/<tk:table [^>]*\bresizable="resizable"[^>]* column-max-min-width="250"/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table [^>]*\bresizable=/', columnResizableHtml(PostsTable::class));
});

test('the cells that span the table follow the columns that are shown', function () {
    expect(columnResizableHtml(PostsTableWithResizableColumns::class))->toMatch('/<tk:table.row.no-records colspan="5" empty:size="sm" x-bind:colspan="columnColspan\(\)"/');

    Post::create(['title' => 'Hello']);

    $html = columnResizableDecode(Livewire::test(PostsTableWithResizableColumns::class)->call('toggleDataTableRow', 'posts', 1)->html());

    expect($html)->toMatch('/<tk:table.row.expanded wire:key="row-1-expanded" colspan="5" x-bind:colspan="columnColspan\(\)"/');
});

test('a resizable table offers to reset the columns from the settings menu', function () {
    Livewire::test(PostsTableWithResizableColumns::class)
        ->assertSeeHtml('label="Reset columns"')
        ->assertSeeHtml('x-on:click="columnReset()"');
});

test('columns can be made resizable through config', function () {
    config(['datatable.resizable_columns' => true]);

    Livewire::test(PostsTable::class)
        ->assertSeeHtml('<tk:table.colgroup>');
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped.
 */
function columnResizableHtml(string $component): string
{
    return columnResizableDecode(Livewire::test($component)->html());
}

function columnResizableDecode(string $html): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode($html, ENT_QUOTES));
}
