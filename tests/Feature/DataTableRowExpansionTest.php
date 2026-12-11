<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\Fixtures\PostsTable;
use Datalogix\DataTable\Tests\Fixtures\PostsTableWithExpandableRows;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class, RendersTallKitStubs::class);

beforeEach(function () {
    PostsTableWithExpandableRows::$built = 0;
});

test('no expansion is built until a row is opened', function () {
    $this->createPosts(10);

    Livewire::test(PostsTableWithExpandableRows::class)
        ->assertDontSee('Details of');

    expect(PostsTableWithExpandableRows::$built)->toBe(0);
});

test('opening a row builds only its expansion and keeps it open across requests', function () {
    $post = Post::create(['title' => 'First']);
    Post::create(['title' => 'Second']);

    $test = Livewire::test(PostsTableWithExpandableRows::class)
        ->call('toggleDataTableRow', 'posts', $post->id)
        ->assertSee('Details of First')
        ->assertDontSee('Details of Second')
        ->assertSeeHtml('data-expanded="open"');

    expect(PostsTableWithExpandableRows::$built)->toBe(1);

    // Any other request (here, a page change) renders it open again instead of closing it.
    $test->call('pageDataTableTo', 'posts', 1)->assertSee('Details of First');
});

test('toggling an open row closes it', function () {
    $post = Post::create(['title' => 'First']);

    Livewire::test(PostsTableWithExpandableRows::class)
        ->call('toggleDataTableRow', 'posts', $post->id)
        ->call('toggleDataTableRow', 'posts', (string) $post->id)
        ->assertSet('dataTableExpandedRows', ['posts' => []])
        ->assertDontSee('Details of First');
});

test('closing one open row keeps the others open', function () {
    $first = Post::create(['title' => 'First']);
    $second = Post::create(['title' => 'Second']);

    Livewire::test(PostsTableWithExpandableRows::class)
        ->call('toggleDataTableRow', 'posts', $first->id)
        ->call('toggleDataTableRow', 'posts', $second->id)
        ->call('toggleDataTableRow', 'posts', $first->id)
        ->assertSet('dataTableExpandedRows', ['posts' => [(string) $second->id]])
        ->assertSee('Details of Second')
        ->assertDontSee('Details of First');
});

test('a row open in one table is not open in another', function () {
    $post = Post::create(['title' => 'First']);

    $test = Livewire::test(PostsTableWithExpandableRows::class)->call('toggleDataTableRow', 'posts', $post->id);

    expect($test->instance()->isDataTableRowExpanded('posts', $post->id))->toBeTrue();
    expect($test->instance()->isDataTableRowExpanded('comments', $post->id))->toBeFalse();
});

test('each row has the toggle call on its expand button', function () {
    $post = Post::create(['title' => 'First']);

    $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("button:x-on:click=\"\$wire.toggleDataTableRow('posts', {$post->id})\"", $html);
});

test('the list of open rows is bounded', function () {
    $test = Livewire::test(PostsTableWithExpandableRows::class);

    foreach (range(1, 101) as $key) {
        $test->instance()->toggleDataTableRow('posts', $key);
    }

    $open = $test->instance()->dataTableExpandedRows['posts'];

    expect($open)->toHaveCount(100);
    expect($open[0])->toBe('2');
    expect($open[99])->toBe('101');
});

test('a table without expandable rows refuses the toggle', function () {
    $this->expectException(LogicException::class);
    $this->expectExceptionMessage('Data table [posts] has no expandable rows.');

    Livewire::test(PostsTable::class)->call('toggleDataTableRow', 'posts', 1);
});

test('the client cannot set the open rows directly', function () {
    $this->expectException(CannotUpdateLockedPropertyException::class);

    Livewire::test(PostsTableWithExpandableRows::class)->set('dataTableExpandedRows', ['posts' => ['1']]);
});

test('a closed row shows a loading indicator while its expansion is built', function () {
    $post = Post::create(['title' => 'First']);

    $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->html(), ENT_QUOTES);

    $this->assertStringContainsString("wire:target=\"toggleDataTableRow('posts', {$post->id})\"", $html);

    $html = html_entity_decode(Livewire::test(PostsTableWithExpandableRows::class)->call('toggleDataTableRow', 'posts', $post->id)->html(), ENT_QUOTES);

    $this->assertStringNotContainsString("wire:target=\"toggleDataTableRow('posts', {$post->id})\"", $html);
});
