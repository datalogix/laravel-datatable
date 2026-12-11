<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\MultiplePostsTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class);

test('resolving a data table method that does not exist on the component throws a logic exception', function () {
    $post = Post::create(['title' => 'First post']);

    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [missing] is not defined on the component.');

    Livewire::test(PostsTable::class)
        ->call('runDataTableAction', 'missing', 'approve', $post->id);
});

test('resolving a method that does not return a builder throws a logic exception', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [render] must be a public method without required parameters declaring a DataTableBuilder return type.');

    Livewire::test(PostsTable::class)
        ->call('runDataTableAction', 'render', 'approve', 1);
});

/**
 * @return array<string, array{string, array<int, mixed>, string}>
 */
dataset('stateActionsOnKeysThatAreNoTable', function () {
    $cases = [];

    foreach (['sortDataTableBy' => ['title'], 'pageDataTableTo' => [2], 'resetDataTableState' => []] as $method => $arguments) {
        $cases["{$method} on a table name"] = [$method, $arguments, 'first'];
        $cases["{$method} on a method that is no table"] = [$method, $arguments, 'render'];
        $cases["{$method} on a missing method"] = [$method, $arguments, 'missing'];
    }

    return $cases;
});

test('a state action on a key that is no table throws a logic exception', function (string $method, array $arguments, string $key) {
    $this->expectException(LogicException::class);

    Livewire::test(MultiplePostsTable::class)
        ->call($method, $key, ...$arguments);
})->with('stateActionsOnKeysThatAreNoTable');
