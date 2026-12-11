<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithFilterableColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;

uses(TestCase::class, RendersTallKitStubs::class);

test('the column layout is kept under a key of its own component', function () {
    $name = app('livewire.finder')->normalizeName(PostsTable::class);

    Livewire::test(PostsTable::class)->assertSeeHtml("persist=\"datatable.{$name}.posts\"");
});

test('two components with a same named table keep separate layouts', function () {
    $first = Livewire::test(PostsTable::class);
    $second = Livewire::test(PostsTableWithFilterableColumn::class);

    $firstKey = $first->instance()->dataTableStorageKey($first->instance()->posts());
    $secondKey = $second->instance()->dataTableStorageKey($second->instance()->posts());

    $this->assertNotSame($firstKey, $secondKey);
    expect($firstKey)->toEndWith('.posts');
    expect($secondKey)->toEndWith('.posts');
});

test('a persist key tells two instances of one component apart', function () {
    $component = Livewire::test(PostsTable::class)->instance();
    $builder = $component->posts();

    expect($component->dataTableStorageKey($builder))->toBe('datatable.'.$component->getName().'.posts');
    expect($component->dataTableStorageKey($builder->persistKey('category-1')))->toBe('datatable.'.$component->getName().'.posts.category-1');
    expect($builder->getPersistKey())->toBe('category-1');
    expect($builder->persistKey('')->getPersistKey())->toBeNull();
});
