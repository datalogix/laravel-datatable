<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithDefaultSort;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('a header click tells the server whether shift was held', function () {
    $html = html_entity_decode(Livewire::test(PostsTableWithDefaultSort::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("sortableAction=\"sortDataTableBy('posts', 'slug', \$event.shiftKey)\"", $html);
});

test('with one sort no header shows a priority', function () {
    $this->assertStringNotContainsString('container:suffix', Livewire::test(PostsTableWithDefaultSort::class)->html());
});

test('with several sorts each sorted header shows its place', function () {
    $html = Livewire::test(PostsTableWithDefaultSort::class)
        ->call('sortDataTableBy', 'posts', 'slug', true)
        ->html();

    expect($html)->toMatch('/name="title"[^>]*container:suffix="1"/');
    expect($html)->toMatch('/name="slug"[^>]*container:suffix="2"/');
});

test('with several sorts each sorted header is named with its place', function () {
    $html = Livewire::test(PostsTableWithDefaultSort::class)
        ->call('sortDataTableBy', 'posts', 'slug', true)
        ->html();

    expect($html)->toMatch('/name="title"[^>]*container:aria-label="Title \(sort 1\)"/');
    expect($html)->toMatch('/name="slug"[^>]*container:aria-label="Slug \(sort 2\)"/');
});

test('with one sort a header is named by its label alone', function () {
    $this->assertStringNotContainsString('container:aria-label', Livewire::test(PostsTableWithDefaultSort::class)->html());
});

test('the sort place in a headers name is translated', function () {
    app()->setLocale('pt_BR');

    $html = Livewire::test(PostsTableWithDefaultSort::class)
        ->call('sortDataTableBy', 'posts', 'slug', true)
        ->html();

    expect($html)->toMatch('/name="slug"[^>]*container:aria-label="Slug \(ordenação 2\)"/');
});

test('a header says how its column is sorted and only a sortable one sorts', function () {
    $header = fn (string $html, string $name) => preg_match('/<tk:table.column name="'.$name.'"[^>]*>/', $html, $match) ? $match[0] : $this->fail("No header for [{$name}].");

    $unsorted = html_entity_decode(Livewire::test(PostsTable::class)->html(), ENT_QUOTES);
    $sorted = html_entity_decode(Livewire::test(PostsTable::class)->set('dataTableStates.posts.sorts', ['title' => 'desc'])->html(), ENT_QUOTES);

    $this->assertStringContainsString(' sortable="sortable"', $header($unsorted, 'title'));
    $this->assertStringContainsString(' sortable="desc"', $header($sorted, 'title'));
    $this->assertDoesNotMatchRegularExpression('/\ssortable="/', $header($unsorted, 'slug'));
});
