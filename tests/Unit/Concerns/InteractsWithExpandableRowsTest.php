<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;

uses(TestCase::class);

test('is expandable is false by default', function () {
    $builder = DataTableBuilder::make(key: 'expandable-none')->for(Post::class);

    expect($builder->isExpandable())->toBeFalse();
});

test('is expandable is true once configured', function () {
    $builder = DataTableBuilder::make(key: 'expandable-configured')
        ->for(Post::class)
        ->expandable(fn ($row) => 'details');

    expect($builder->isExpandable())->toBeTrue();
});

test('build row expansion renders a plain string return value', function () {
    $post = Post::create(['title' => 'Hello']);

    $builder = DataTableBuilder::make(key: 'expandable-string')
        ->for(Post::class)
        ->expandable(fn ($row) => "Details for {$row->title}");

    expect($builder->buildRowExpansion($post))->toBe('Details for Hello');
});

test('build row expansion escapes a plain string return value', function () {
    $builder = DataTableBuilder::make(key: 'expandable-escaped')
        ->for(Post::class)
        ->expandable(fn ($row) => '<b>bold</b>');

    expect($builder->buildRowExpansion(null))->toBe('&lt;b&gt;bold&lt;/b&gt;');
});

test('build row expansion renders an htmlable return value as is', function () {
    $html = new class implements Htmlable
    {
        public function toHtml(): string
        {
            return '<strong>raw</strong>';
        }
    };

    $builder = DataTableBuilder::make(key: 'expandable-htmlable')
        ->for(Post::class)
        ->expandable(fn ($row) => $html);

    expect($builder->buildRowExpansion(null))->toBe('<strong>raw</strong>');
});

test('build row expansion renders a view return value', function () {
    $post = Post::create(['title' => 'Hello']);

    $builder = DataTableBuilder::make(key: 'expandable-view')
        ->for(Post::class)
        ->expandable(fn ($row) => view('fixtures::simple-view', ['row' => $row]));

    expect(trim($builder->buildRowExpansion($post)))->toBe('<p>Expanded Hello</p>');
});
