<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithColumnsOptingIn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithColumnsOptingOut;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFixedColumns;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithHiddenColumn;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithStickyColumns;
use Datalogix\DataTable\Tests\Support\ComparesTallKitColumnAttributes;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, ComparesTallKitColumnAttributes::class, RendersTallKitStubs::class);

test('each header cell gets what its own column can do', function () {
    $html = columnOptionsHtml(PostsTableWithColumnsOptingOut::class);

    // A column pinned from the start keeps its place: it is not dragged.
    $this->assertStringContainsString(' resizable="resizable" sticky="left"', header($html, 'title'));
    $this->assertStringNotContainsString(' draggable=', header($html, 'title'));
    $this->assertStringContainsString(' draggable="draggable" resizable="resizable"', header($html, 'is_admin'));
    $this->assertDoesNotMatchRegularExpression('/\s(draggable|resizable|sticky|hidden)="/', header($html, 'slug'));

    $hidden = columnOptionsHtml(PostsTableWithHiddenColumn::class);

    $this->assertStringContainsString(' hidden="hidden"', header($hidden, 'slug'));
    $this->assertStringNotContainsString(' hidden=', header($hidden, 'title'));
});

test('each body cell is pinned or hidden like its column', function () {
    Post::create(['title' => 'Hello', 'slug' => 'hello']);

    $sticky = columnOptionsHtml(PostsTableWithStickyColumns::class);
    $hidden = columnOptionsHtml(PostsTableWithHiddenColumn::class);

    $this->assertStringContainsString(' column="title" sticky="left"', cell($sticky, 'title'));
    $this->assertStringNotContainsString(' sticky=', cell($sticky, 'slug'));
    $this->assertStringContainsString(' column="slug" hidden="hidden"', cell($hidden, 'slug'));
    $this->assertStringNotContainsString(' hidden=', cell($hidden, 'title'));
});

test('each header cell gets only what its own column opted in to', function () {
    $html = columnOptionsHtml(PostsTableWithColumnsOptingIn::class);

    $this->assertDoesNotMatchRegularExpression('/\s(draggable|resizable)="/', header($html, 'title'));
    $this->assertStringContainsString(' resizable="resizable"', header($html, 'slug'));
    $this->assertStringNotContainsString(' draggable=', header($html, 'slug'));
    $this->assertStringContainsString(' draggable="draggable"', header($html, 'is_admin'));
    $this->assertStringNotContainsString(' resizable=', header($html, 'is_admin'));
});

test('dragging is handed to the table when only some columns opt in to it', function () {
    $html = columnOptionsHtml(PostsTableWithColumnsOptingIn::class);

    expect($html)->toMatch('/<tk:table [^>]*\bdraggable="draggable"/');
    $this->assertStringContainsString('label="Reset columns"', $html);
});

test('a table where only one column opts in to resizing still gets the layout', function () {
    Livewire::test(PostsTableWithColumnsOptingIn::class)
        ->assertSeeHtml('<tk:table.colgroup>');
});

test('a table without any column that can be dragged or resized offers no reset', function () {
    config(['datatable.draggable_columns' => false, 'datatable.resizable_columns' => false, 'datatable.toggleable_columns' => false]);

    Livewire::test(PostsTableWithStickyColumns::class)
        ->assertDontSeeHtml('label="Reset columns"')
        ->assertDontSeeHtml('<tk:table.colgroup>');
});

test('the filter row cell of a sticky column is pinned at the offset of its column', function () {
    $component = Livewire::test(PostsTableWithStickyColumns::class);

    foreach (['title', 'is_admin'] as $column) {
        $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes($column, sticky: 'left')));
    }

    $component->assertSeeHtml($this->filterCellHtml($this->tallKitColumnAttributes('slug')));
});

test('the header has the expand select all and actions columns', function () {
    $html = columnOptionsHtml(PostsTableWithFixedColumns::class);

    expect($html)->toMatch('/<tk:table.columns.row>\s*<tk:table.column.expanded \/>\s*<tk:table.column.select-all \/>\s*<tk:table.column name="title"/');
    expect($html)->toMatch('/<tk:table.column label="Actions" class="w-0" sticky="sticky" \/>\s*<\/tk:table.columns.row>/');
});

/**
 * The component as it renders, entities decoded and Livewire's morph markers dropped, so a pattern can follow
 * one tag to the next.
 */
function columnOptionsHtml(string $component): string
{
    return preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', html_entity_decode(Livewire::test($component)->html(), ENT_QUOTES));
}

/**
 * The header cell of a column as the stub renders it.
 */
function header(string $html, string $name): string
{
    expect(preg_match('/<tk:table.column name="'.$name.'"[^>]*>/', $html, $match))->toBe(1, "No header for [{$name}].");

    return $match[0];
}

/**
 * The body cell of a column, in the first row, as the stub renders it.
 */
function cell(string $html, string $name): string
{
    expect(preg_match('/<tk:table.cell wire:key="cell-1-'.$name.'"[^>]*>/', $html, $match))->toBe(1, "No cell for [{$name}].");

    return $match[0];
}
