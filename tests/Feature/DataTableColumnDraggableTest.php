<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDraggableColumns;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('a draggable table offers to reset the order from the settings menu', function () {
    config(['datatable.resizable_columns' => false]);

    Livewire::test(PostsTableWithDraggableColumns::class)
        ->assertSeeHtml('label="Reset columns"')
        ->assertSeeHtml('x-on:click="columnReset()"');
});

test('the header cells are the row the table lets the columns be dragged from', function () {
    expect(columnDraggableHtml(PostsTableWithDraggableColumns::class))->toMatch('/<tk:table.columns.row>\s*<tk:table.column name="title" label="Title" draggable="draggable" \/>\s*<tk:table.column name="slug" label="Slug" draggable="draggable" hidden="hidden" \/>/');
});

test('a column that opts in to dragging alone gets no grip', function () {
    $html = columnDraggableHtml(PostsTableWithOneDraggableColumn::class);

    expect($html)->toMatch('/<tk:table.column name="title"[^>]*>/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table.column name="title"[^>]*\sdraggable="/', $html);
});

test('the table is told whether columns can be dragged and where to keep the order', function () {
    $component = Livewire::test(PostsTableWithDraggableColumns::class);
    $key = $component->instance()->dataTableStorageKey($component->instance()->posts());

    expect(columnDraggableDecode($component->html()))->toMatch('/<tk:table [^>]*\bdraggable="draggable" persist="'.preg_quote($key, '/').'"/');
    $this->assertDoesNotMatchRegularExpression('/<tk:table [^>]*\bdraggable=/', columnDraggableHtml(PostsTable::class));
});

test('columns can be made draggable through config', function () {
    config(['datatable.draggable_columns' => true, 'datatable.resizable_columns' => false]);

    Livewire::test(PostsTable::class)
        ->assertSeeHtml('label="Reset columns"');
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped.
 */
function columnDraggableHtml(string $component): string
{
    return columnDraggableDecode(Livewire::test($component)->html());
}

function columnDraggableDecode(string $html): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode($html, ENT_QUOTES));
}

/**
 * A column opting in alone, on a table that does not: one column has nothing to be reordered with, so no grip.
 */
class PostsTableWithOneDraggableColumn extends PostsTable
{
    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->draggable())
            ->column(TextColumn::make('slug'));
    }
}
